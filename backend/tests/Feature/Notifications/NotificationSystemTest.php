<?php

namespace Tests\Feature\Notifications;

use App\Jobs\SendEmailNotificationJob;
use App\Jobs\SendTelegramNotificationJob;
use App\Mail\MonitorDownMail;
use App\Mail\MonitorRecoveredMail;
use App\Mail\TestNotificationMail;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Services\Monitoring\DnsResolver;
use App\Services\Monitoring\HttpProbeClient;
use App\Services\Monitoring\HttpProbeResult;
use App\Services\Monitoring\MonitorCheckService;
use App\Services\Monitoring\ValidatedEndpoint;
use App\Services\Notifications\NotificationDispatcherService;
use App\Services\Notifications\NotificationMessageFormatter;
use App\Services\Notifications\SecretRedactor;
use App\Services\Notifications\TelegramClient;
use App\Services\Notifications\TelegramDeliveryResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class NotificationSystemTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
    }

    public function test_all_notification_endpoints_require_authentication(): void
    {
        $log = NotificationLog::factory()->create();

        $this->getJson('/api/v1/notifications/settings')->assertUnauthorized();
        $this->putJson('/api/v1/notifications/settings', [])->assertUnauthorized();
        $this->postJson('/api/v1/notifications/test/email')->assertUnauthorized();
        $this->postJson('/api/v1/notifications/test/telegram')->assertUnauthorized();
        $this->getJson('/api/v1/notifications/logs')->assertUnauthorized();
        $this->getJson("/api/v1/notifications/logs/{$log->id}")->assertUnauthorized();
    }

    public function test_administrator_can_retrieve_and_update_settings_without_exposing_secrets(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.com',
            'mail.mailers.smtp.password' => 'SuperSecretSmtpPass999!',
            'services.telegram.bot_token' => '123456789:AAFakeBotTokenSecretXYZ12345',
            'services.telegram.chat_id' => '987654321',
        ]);

        $getResponse = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/notifications/settings');

        $getResponse
            ->assertOk()
            ->assertJsonPath('data.email_enabled', false)
            ->assertJsonPath('data.telegram_enabled', false)
            ->assertJsonPath('data.server_config.smtp_configured', true)
            ->assertJsonPath('data.server_config.telegram_bot_configured', true);

        $rawBody = $getResponse->getContent();
        $this->assertStringNotContainsString('SuperSecretSmtpPass999!', (string) $rawBody);
        $this->assertStringNotContainsString('123456789:AAFakeBotTokenSecretXYZ12345', (string) $rawBody);

        $updateResponse = $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/notifications/settings', [
                'email_enabled' => true,
                'email_recipient' => 'ops@example.com',
                'email_notify_down' => true,
                'email_notify_recovered' => true,
                'telegram_enabled' => true,
                'telegram_chat_id' => '-1001234567890',
                'telegram_notify_down' => true,
                'telegram_notify_recovered' => false,
                'max_retry_attempts' => 4,
                'retry_backoff_seconds' => 45,
            ]);

        $updateResponse
            ->assertOk()
            ->assertJsonPath('data.email_enabled', true)
            ->assertJsonPath('data.email_recipient', 'ops@example.com')
            ->assertJsonPath('data.telegram_enabled', true)
            ->assertJsonPath('data.telegram_chat_id', '-1001234567890')
            ->assertJsonPath('data.telegram_notify_recovered', false)
            ->assertJsonPath('data.max_retry_attempts', 4)
            ->assertJsonPath('data.retry_backoff_seconds', 45);

        $this->assertDatabaseCount('notification_settings', 1);
    }

    public function test_settings_validation_rejects_invalid_email_and_chat_id(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/notifications/settings', [
                'email_enabled' => true,
                'email_recipient' => 'not-an-email',
                'email_notify_down' => true,
                'email_notify_recovered' => true,
                'telegram_enabled' => true,
                'telegram_chat_id' => 'invalid_chat_id',
                'telegram_notify_down' => true,
                'telegram_notify_recovered' => true,
                'max_retry_attempts' => 20,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email_recipient', 'telegram_chat_id', 'max_retry_attempts']);
    }

    public function test_email_job_sends_down_and_recovered_emails_and_is_idempotent(): void
    {
        Mail::fake();

        $monitor = Monitor::factory()->create([
            'name' => 'Billing <Portal>',
            'url' => 'https://billing.example.com',
        ]);
        $incident = Incident::factory()->for($monitor)->create([
            'description' => 'Connection timed out after 15s.',
        ]);

        $downLog = NotificationLog::factory()->pending()->create([
            'monitor_id' => $monitor->id,
            'incident_id' => $incident->id,
            'channel' => NotificationLog::CHANNEL_EMAIL,
            'event_type' => NotificationLog::EVENT_MONITOR_DOWN,
            'recipient' => 'admin@example.com',
            'subject' => '[UptimeWatch] DOWN: Billing <Portal>',
        ]);

        $job = new SendEmailNotificationJob($downLog->id);
        $job->handle(app(NotificationMessageFormatter::class));

        Mail::assertSent(MonitorDownMail::class, 1);

        $downLog->refresh();
        $this->assertSame(NotificationLog::STATUS_SENT, $downLog->status);
        $this->assertSame(1, $downLog->attempts);
        $this->assertNotNull($downLog->sent_at);

        // Re-running the same job after sent must NOT send a duplicate email
        $job->handle(app(NotificationMessageFormatter::class));
        Mail::assertSent(MonitorDownMail::class, 1);

        // Recovery email
        $incident->update([
            'status' => Incident::STATUS_RESOLVED,
            'resolved_at' => now(),
        ]);

        $recoveredLog = NotificationLog::factory()->pending()->create([
            'monitor_id' => $monitor->id,
            'incident_id' => $incident->id,
            'channel' => NotificationLog::CHANNEL_EMAIL,
            'event_type' => NotificationLog::EVENT_MONITOR_RECOVERED,
            'recipient' => 'admin@example.com',
        ]);

        (new SendEmailNotificationJob($recoveredLog->id))->handle(app(NotificationMessageFormatter::class));
        Mail::assertSent(MonitorRecoveredMail::class, 1);
        $this->assertSame(NotificationLog::STATUS_SENT, $recoveredLog->fresh()->status);
    }

    public function test_email_job_handles_smtp_failure_and_redacts_secrets(): void
    {
        config(['mail.mailers.smtp.password' => 'TopSecretSmtp987']);

        Mail::shouldReceive('to')
            ->once()
            ->andThrow(new RuntimeException('SMTP auth failed with password=TopSecretSmtp987'));

        $log = NotificationLog::factory()->pending()->create([
            'channel' => NotificationLog::CHANNEL_EMAIL,
            'event_type' => NotificationLog::EVENT_TEST,
            'recipient' => 'admin@example.com',
        ]);

        $job = new SendEmailNotificationJob($log->id, 2, 15);

        try {
            $job->handle(app(NotificationMessageFormatter::class));
            $this->fail('Expected SendEmailNotificationJob to throw on transient SMTP failure.');
        } catch (RuntimeException $exception) {
            $this->assertStringNotContainsString('TopSecretSmtp987', $exception->getMessage());
            $this->assertStringContainsString('[REDACTED]', $exception->getMessage());
        }

        $log->refresh();
        $this->assertSame(NotificationLog::STATUS_PENDING, $log->status);
        $this->assertSame(1, $log->attempts);
        $this->assertStringNotContainsString('TopSecretSmtp987', (string) $log->error_message);

        // Final failed() marks status as failed
        $job->failed(new RuntimeException('SMTP auth failed with password=TopSecretSmtp987'));
        $log->refresh();
        $this->assertSame(NotificationLog::STATUS_FAILED, $log->status);
        $this->assertStringNotContainsString('TopSecretSmtp987', (string) $log->error_message);
    }

    public function test_telegram_client_and_job_deliver_handle_invalid_transient_and_permanent_errors_safely(): void
    {
        config([
            'services.telegram.bot_token' => '987654321:AAFakeSecretTelegramToken999',
            'services.telegram.api_base_url' => 'https://api.telegram.org',
        ]);

        Http::fake([
            'https://api.telegram.org/*' => Http::sequence()
                ->push(['ok' => true, 'result' => ['message_id' => 4242]], 200)
                ->push('not-json', 502)
                ->push(['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot was blocked by the user'], 403),
        ]);

        $formatter = app(NotificationMessageFormatter::class);
        $monitor = Monitor::factory()->create(['name' => 'Shop <script>alert(1)</script>', 'url' => 'https://shop.example.com']);
        $incident = Incident::factory()->for($monitor)->create(['description' => 'HTTP 503']);
        $formattedMessage = $formatter->telegramDownMessage($monitor, $incident);

        $this->assertStringContainsString('&lt;script&gt;', $formattedMessage);
        $this->assertStringNotContainsString('<script>', $formattedMessage);

        // 1. Successful Telegram delivery
        $okLog = NotificationLog::factory()->pending()->create([
            'monitor_id' => $monitor->id,
            'incident_id' => $incident->id,
            'channel' => NotificationLog::CHANNEL_TELEGRAM,
            'event_type' => NotificationLog::EVENT_MONITOR_DOWN,
            'recipient' => '123456789',
            'message' => $formattedMessage,
        ]);

        (new SendTelegramNotificationJob($okLog->id))->handle(app(TelegramClient::class));
        $okLog->refresh();
        $this->assertSame(NotificationLog::STATUS_SENT, $okLog->status);
        $this->assertSame('Telegram message_id=4242', $okLog->provider_response);
        $this->assertNotNull($okLog->sent_at);

        // 2. Invalid non-JSON 502 response -> transient failure (throws for retry)
        $transientLog = NotificationLog::factory()->pending()->create([
            'channel' => NotificationLog::CHANNEL_TELEGRAM,
            'event_type' => NotificationLog::EVENT_TEST,
            'recipient' => '123456789',
            'message' => 'Test message',
        ]);

        try {
            (new SendTelegramNotificationJob($transientLog->id))->handle(app(TelegramClient::class));
            $this->fail('Expected transient Telegram failure to rethrow for retry.');
        } catch (RuntimeException) {
            // expected
        }

        $transientLog->refresh();
        $this->assertSame(NotificationLog::STATUS_PENDING, $transientLog->status);
        $this->assertStringContainsString('invalid non-JSON', (string) $transientLog->error_message);
        $this->assertStringNotContainsString('AAFakeSecretTelegramToken999', (string) $transientLog->error_message);

        // 3. Permanent 403 error -> marks FAILED immediately without retrying
        $permanentLog = NotificationLog::factory()->pending()->create([
            'channel' => NotificationLog::CHANNEL_TELEGRAM,
            'event_type' => NotificationLog::EVENT_TEST,
            'recipient' => '123456789',
            'message' => 'Test message',
        ]);

        (new SendTelegramNotificationJob($permanentLog->id))->handle(app(TelegramClient::class));
        $permanentLog->refresh();
        $this->assertSame(NotificationLog::STATUS_FAILED, $permanentLog->status);
        $this->assertStringContainsString('bot was blocked', (string) $permanentLog->error_message);
        $this->assertStringNotContainsString('AAFakeSecretTelegramToken999', (string) $permanentLog->error_message);
    }

    public function test_monitoring_engine_dispatches_down_and_recovery_notifications_with_idempotency(): void
    {
        Queue::fake();
        config(['services.telegram.bot_token' => '111222333:AAFakeTokenForQueueTest']);

        NotificationSetting::current()->update([
            'email_enabled' => true,
            'email_recipient' => 'ops@example.com',
            'email_notify_down' => true,
            'email_notify_recovered' => true,
            'telegram_enabled' => true,
            'telegram_chat_id' => '555666777',
            'telegram_notify_down' => true,
            'telegram_notify_recovered' => true,
        ]);

        $this->app->bind(DnsResolver::class, fn () => new class implements DnsResolver
        {
            public function resolveIps(string $hostname): array
            {
                return ['93.184.216.34'];
            }
        });

        $this->app->bind(HttpProbeClient::class, fn () => new class implements HttpProbeClient
        {
            public function probe(ValidatedEndpoint $endpoint, int $timeoutSeconds): HttpProbeResult
            {
                return HttpProbeResult::response(503, 180);
            }
        });

        $monitor = Monitor::factory()->create([
            'name' => 'Core App',
            'url' => 'https://core.example.com',
            'current_status' => Monitor::STATUS_UP,
        ]);

        // 1st failed check -> NO incident, NO notifications
        app(MonitorCheckService::class)->execute($monitor->id);
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('notification_logs', 0);

        // 2nd consecutive failed check -> opens incident, queues 1 email + 1 Telegram DOWN alert
        app(MonitorCheckService::class)->execute($monitor->id);
        Queue::assertPushed(SendEmailNotificationJob::class, 1);
        Queue::assertPushed(SendTelegramNotificationJob::class, 1);
        $this->assertDatabaseCount('notification_logs', 2);

        // 3rd consecutive failed check -> NO duplicate DOWN notifications
        app(MonitorCheckService::class)->execute($monitor->id);
        Queue::assertPushed(SendEmailNotificationJob::class, 1);
        Queue::assertPushed(SendTelegramNotificationJob::class, 1);
        $this->assertDatabaseCount('notification_logs', 2);

        // Explicit duplicate dispatch call for same incident must also be blocked by idempotency_key
        $openIncident = Incident::query()->firstOrFail();
        app(NotificationDispatcherService::class)->dispatchMonitorDown($monitor->fresh(), $openIncident);
        $this->assertDatabaseCount('notification_logs', 2);

        // Recovery check -> resolves incident, queues 1 email + 1 Telegram RECOVERY alert
        $this->app->bind(HttpProbeClient::class, fn () => new class implements HttpProbeClient
        {
            public function probe(ValidatedEndpoint $endpoint, int $timeoutSeconds): HttpProbeResult
            {
                return HttpProbeResult::response(200, 90);
            }
        });

        app(MonitorCheckService::class)->execute($monitor->id);
        Queue::assertPushed(SendEmailNotificationJob::class, 2);
        Queue::assertPushed(SendTelegramNotificationJob::class, 2);
        $this->assertDatabaseCount('notification_logs', 4);

        // Next healthy check -> idempotent, no extra notifications
        app(MonitorCheckService::class)->execute($monitor->id);
        $this->assertDatabaseCount('notification_logs', 4);
    }

    public function test_disabled_channels_and_event_preferences_suppress_notifications(): void
    {
        Queue::fake();
        config(['services.telegram.bot_token' => '111222333:AAFakeTokenForDisabledTest']);

        NotificationSetting::current()->update([
            'email_enabled' => true,
            'email_recipient' => 'ops@example.com',
            'email_notify_down' => false,
            'email_notify_recovered' => true,
            'telegram_enabled' => false,
            'telegram_chat_id' => '555666777',
            'telegram_notify_down' => true,
            'telegram_notify_recovered' => true,
        ]);

        $monitor = Monitor::factory()->create();
        $incident = Incident::factory()->for($monitor)->create();

        app(NotificationDispatcherService::class)->dispatchMonitorDown($monitor, $incident);
        Queue::assertNothingPushed();

        $incident->update(['status' => Incident::STATUS_RESOLVED, 'resolved_at' => now()]);
        app(NotificationDispatcherService::class)->dispatchMonitorRecovered($monitor, $incident);

        Queue::assertPushed(SendEmailNotificationJob::class, 1);
        Queue::assertNotPushed(SendTelegramNotificationJob::class);
    }

    public function test_notification_dispatcher_failure_never_breaks_monitoring_checks_or_incidents(): void
    {
        $this->app->bind(DnsResolver::class, fn () => new class implements DnsResolver
        {
            public function resolveIps(string $hostname): array
            {
                return ['93.184.216.34'];
            }
        });

        $this->app->bind(HttpProbeClient::class, fn () => new class implements HttpProbeClient
        {
            public function probe(ValidatedEndpoint $endpoint, int $timeoutSeconds): HttpProbeResult
            {
                return HttpProbeResult::response(500, 120);
            }
        });

        $this->mock(NotificationDispatcherService::class, function ($mock): void {
            $mock->shouldReceive('dispatchMonitorDown')
                ->once()
                ->andThrow(new RuntimeException('Queue broker down'));
        });

        $monitor = Monitor::factory()->create([
            'consecutive_failures' => 1,
            'current_status' => Monitor::STATUS_UP,
        ]);

        $check = app(MonitorCheckService::class)->execute($monitor->id);

        $this->assertNotNull($check);
        $this->assertSame(Monitor::STATUS_DOWN, $monitor->fresh()->current_status);
        $this->assertDatabaseCount('incidents', 1);
    }

    public function test_test_endpoints_queue_jobs_enforce_rate_limits_and_logs_filter_and_paginate(): void
    {
        Queue::fake();
        config(['services.telegram.bot_token' => '999888777:AAFakeTokenForTestEndpoint']);

        NotificationSetting::current()->update([
            'email_enabled' => true,
            'email_recipient' => 'admin@example.com',
            'telegram_enabled' => true,
            'telegram_chat_id' => '123456789',
        ]);

        $emailTest = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/notifications/test/email');

        $emailTest
            ->assertAccepted()
            ->assertJsonPath('data.channel', 'email')
            ->assertJsonPath('data.event_type', 'test')
            ->assertJsonPath('data.status', 'pending');

        $telegramTest = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/notifications/test/telegram');

        $telegramTest
            ->assertAccepted()
            ->assertJsonPath('data.channel', 'telegram')
            ->assertJsonPath('data.event_type', 'test')
            ->assertJsonPath('data.status', 'pending');

        Queue::assertPushed(SendEmailNotificationJob::class, 1);
        Queue::assertPushed(SendTelegramNotificationJob::class, 1);

        // Trigger rate limit (5 total requests/min on notification-test limiter -> 6th returns 429)
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/notifications/test/email')->assertAccepted();
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/notifications/test/email')->assertAccepted();
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/notifications/test/email')->assertAccepted();
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/notifications/test/email')
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        // Logs filtering, pagination, and detail endpoint
        $logsResponse = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/notifications/logs?channel=telegram&per_page=10');

        $logsResponse
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.channel', 'telegram');

        $logId = $telegramTest->json('data.id');
        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/notifications/logs/{$logId}")
            ->assertOk()
            ->assertJsonPath('data.id', $logId);
    }

    public function test_secret_redactor_scrubs_telegram_bot_urls_and_passwords(): void
    {
        $raw = 'POST https://api.telegram.org/bot123456789:AASecretToken123456/sendMessage failed password=MyPassword123';
        $clean = SecretRedactor::sanitize($raw);

        $this->assertStringNotContainsString('AASecretToken123456', (string) $clean);
        $this->assertStringNotContainsString('MyPassword123', (string) $clean);
        $this->assertStringContainsString('bot[REDACTED]', (string) $clean);
        $this->assertStringContainsString('password=[REDACTED]', (string) $clean);
    }
}
