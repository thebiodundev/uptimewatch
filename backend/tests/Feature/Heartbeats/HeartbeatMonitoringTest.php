<?php

namespace Tests\Feature\Heartbeats;

use App\Mail\MonitorDownMail;
use App\Mail\MonitorRecoveredMail;
use App\Models\HeartbeatEvent;
use App\Models\HeartbeatMonitor;
use App\Models\Incident;
use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use App\Models\StatusPage;
use App\Models\User;
use App\Services\Heartbeats\HeartbeatTokenService;
use App\Services\Notifications\SecretRedactor;
use App\Services\Notifications\TelegramClient;
use App\Services\Notifications\TelegramDeliveryResult;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HeartbeatMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var array<int, array{chat_id: string, text: string}> */
    private array $sentTelegramMessages = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'email' => 'admin@uptimewatch.test',
        ]);

        $this->sentTelegramMessages = [];

        $this->app->bind(TelegramClient::class, function (): TelegramClient {
            return new class($this->sentTelegramMessages) implements TelegramClient
            {
                /** @param array<int, array{chat_id: string, text: string}> $log */
                public function __construct(private array &$log) {}

                public function sendHtmlMessage(string $chatId, string $htmlMessage): TelegramDeliveryResult
                {
                    $this->log[] = [
                        'chat_id' => $chatId,
                        'text' => $htmlMessage,
                    ];

                    return TelegramDeliveryResult::sent('Telegram message accepted.');
                }
            };
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_unauthenticated_users_cannot_access_heartbeat_management_endpoints(): void
    {
        $this->getJson('/api/v1/heartbeats')->assertUnauthorized();
        $this->postJson('/api/v1/heartbeats', [
            'name' => 'Cron',
            'expected_interval_minutes' => 60,
            'grace_period_minutes' => 5,
        ])->assertUnauthorized();
    }

    public function test_create_heartbeat_returns_token_once_and_never_exposes_hash(): void
    {
        Sanctum::actingAs($this->admin);

        $createRes = $this->postJson('/api/v1/heartbeats', [
            'name' => 'Nightly Backup',
            'description' => 'MySQL logical dump cron job',
            'expected_interval_minutes' => 60,
            'grace_period_minutes' => 5,
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('data.name', 'Nightly Backup')
            ->assertJsonPath('data.display_status', 'pending')
            ->assertJsonMissingPath('data.token_hash')
            ->assertJsonStructure([
                'data' => ['id', 'public_id', 'name', 'token_prefix', 'expected_interval_minutes', 'grace_period_minutes'],
                'setup' => ['token', 'endpoint_path', 'endpoint_url'],
            ]);

        $plainToken = (string) $createRes->json('setup.token');
        $heartbeatId = (int) $createRes->json('data.id');

        $this->assertMatchesRegularExpression('/^uwhb_[a-f0-9]{48}$/', $plainToken);

        $stored = HeartbeatMonitor::query()->findOrFail($heartbeatId);
        $this->assertNotSame($plainToken, $stored->token_hash);
        $this->assertSame(hash('sha256', $plainToken), $stored->token_hash);

        // Subsequent GET must NEVER expose the raw token or token_hash
        $showRes = $this->getJson("/api/v1/heartbeats/{$heartbeatId}")
            ->assertOk()
            ->assertJsonMissingPath('data.token_hash')
            ->assertJsonMissingPath('setup');

        $this->assertStringNotContainsString($plainToken, $showRes->getContent());
        $this->assertStringNotContainsString($stored->token_hash, $showRes->getContent());
    }

    public function test_valid_heartbeat_ping_records_event_and_updates_schedule(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 12:00:00', 'UTC'));
        Sanctum::actingAs($this->admin);

        $create = $this->postJson('/api/v1/heartbeats', [
            'name' => 'Invoice Worker',
            'expected_interval_minutes' => 30,
            'grace_period_minutes' => 5,
        ])->assertCreated();

        $token = (string) $create->json('setup.token');
        $id = (int) $create->json('data.id');

        // Send unauthenticated public heartbeat ping
        $ping = $this->postJson("/api/v1/heartbeat/{$token}", [
            'status' => 'ok',
            'job' => 'invoice-sync',
        ], ['User-Agent' => 'UptimeWatch-Test/1.0']);

        $ping->assertOk()
            ->assertExactJson([
                'status' => 'ok',
                'received_at' => '2026-12-27T12:00:00.000000Z',
            ]);

        $monitor = HeartbeatMonitor::query()->findOrFail($id);
        $this->assertSame(HeartbeatMonitor::STATUS_UP, $monitor->current_status);
        $this->assertSame('2026-12-27 12:00:00', $monitor->last_heartbeat_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-27 12:30:00', $monitor->next_expected_at?->utc()->format('Y-m-d H:i:s'));

        $this->assertDatabaseCount('heartbeat_events', 1);
        $event = HeartbeatEvent::query()->firstOrFail();
        $this->assertSame('UptimeWatch-Test/1.0', $event->metadata['user_agent'] ?? null);
        $this->assertSame('ok', $event->metadata['status'] ?? null);
        $this->assertSame('invoice-sync', $event->metadata['job'] ?? null);

        // Events history API returns the recorded ping
        $this->getJson("/api/v1/heartbeats/{$id}/events")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.user_agent', 'UptimeWatch-Test/1.0');
    }

    public function test_invalid_paused_and_deleted_heartbeat_tokens_are_rejected(): void
    {
        Sanctum::actingAs($this->admin);

        // Invalid format & unknown valid-format token both return identical 404
        $this->postJson('/api/v1/heartbeat/not-a-valid-token')
            ->assertNotFound()
            ->assertJsonPath('message', 'Invalid heartbeat endpoint.');

        $fakeToken = 'uwhb_'.str_repeat('a', 48);
        $this->postJson("/api/v1/heartbeat/{$fakeToken}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Invalid heartbeat endpoint.');

        // Create and pause a monitor
        $create = $this->postJson('/api/v1/heartbeats', [
            'name' => 'Paused Cron',
            'expected_interval_minutes' => 15,
            'grace_period_minutes' => 2,
        ])->assertCreated();

        $token = (string) $create->json('setup.token');
        $id = (int) $create->json('data.id');

        $this->patchJson("/api/v1/heartbeats/{$id}/pause")
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.display_status', 'paused');

        $this->postJson("/api/v1/heartbeat/{$token}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Heartbeat monitor is paused.');

        // Soft-delete monitor -> 404
        $this->deleteJson("/api/v1/heartbeats/{$id}")->assertOk();

        $this->postJson("/api/v1/heartbeat/{$token}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Invalid heartbeat endpoint.');
    }

    public function test_missed_heartbeat_grace_period_incident_creation_notifications_and_recovery(): void
    {
        Mail::fake();
        config()->set('services.telegram.bot_token', '123456:TEST_BOT_TOKEN_SECRET');

        NotificationSetting::current()->update([
            'email_enabled' => true,
            'email_recipient' => 'ops@uptimewatch.test',
            'email_notify_down' => true,
            'email_notify_recovered' => true,
            'telegram_enabled' => true,
            'telegram_chat_id' => '99887766',
            'telegram_notify_down' => true,
            'telegram_notify_recovered' => true,
            'notify_on_down' => true,
            'notify_on_recovery' => true,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-27 10:00:00', 'UTC'));
        Sanctum::actingAs($this->admin);

        $create = $this->postJson('/api/v1/heartbeats', [
            'name' => 'Billing Reconciliation',
            'expected_interval_minutes' => 10,
            'grace_period_minutes' => 5,
        ])->assertCreated();

        $token = (string) $create->json('setup.token');
        $id = (int) $create->json('data.id');

        // Initial heartbeat at 10:00 -> next_expected = 10:10, deadline = 10:15
        $this->postJson("/api/v1/heartbeat/{$token}")->assertOk();

        // At 10:14:59 (inside grace period) -> still healthy, NO incident
        Carbon::setTestNow(Carbon::parse('2026-12-27 10:14:59', 'UTC'));
        $this->artisan('uptimewatch:check-heartbeats')->assertSuccessful();

        $this->assertDatabaseCount('incidents', 0);
        $this->assertSame(HeartbeatMonitor::STATUS_UP, HeartbeatMonitor::query()->findOrFail($id)->current_status);

        // At 10:15:01 (past grace period) -> DOWN + 1 incident + Email & Telegram DOWN alerts
        Carbon::setTestNow(Carbon::parse('2026-12-27 10:15:01', 'UTC'));
        $this->artisan('uptimewatch:check-heartbeats')->assertSuccessful();

        $monitor = HeartbeatMonitor::query()->findOrFail($id);
        $this->assertSame(HeartbeatMonitor::STATUS_DOWN, $monitor->current_status);
        $this->assertDatabaseCount('incidents', 1);

        $incident = Incident::query()->firstOrFail();
        $this->assertSame(Incident::SOURCE_HEARTBEAT, $incident->source_type);
        $this->assertSame($id, $incident->heartbeat_monitor_id);
        $this->assertNull($incident->monitor_id);
        $this->assertSame(Incident::STATUS_OPEN, $incident->status);

        Mail::assertSent(MonitorDownMail::class, 1);
        $this->assertCount(1, $this->sentTelegramMessages);
        $this->assertStringContainsString('UPTIMEWATCH HEARTBEAT ALERT', $this->sentTelegramMessages[0]['text']);
        $this->assertStringNotContainsString($token, $this->sentTelegramMessages[0]['text']);

        // Repeated scheduler run while still overdue -> NO duplicate incident, NO duplicate notification
        Carbon::setTestNow(Carbon::parse('2026-12-27 10:20:00', 'UTC'));
        $this->artisan('uptimewatch:check-heartbeats')->assertSuccessful();

        $this->assertDatabaseCount('incidents', 1);
        Mail::assertSent(MonitorDownMail::class, 1);
        $this->assertCount(1, $this->sentTelegramMessages);

        // Heartbeat resumes at 10:25:00 -> automatic recovery + RECOVERY notifications
        Carbon::setTestNow(Carbon::parse('2026-12-27 10:25:00', 'UTC'));
        $this->postJson("/api/v1/heartbeat/{$token}")->assertOk();

        $monitor->refresh();
        $incident->refresh();
        $this->assertSame(HeartbeatMonitor::STATUS_UP, $monitor->current_status);
        $this->assertSame(Incident::STATUS_RESOLVED, $incident->status);
        $this->assertSame('2026-12-27 10:25:00', $incident->resolved_at?->utc()->format('Y-m-d H:i:s'));

        Mail::assertSent(MonitorRecoveredMail::class, 1);
        $this->assertCount(2, $this->sentTelegramMessages);
        $this->assertStringContainsString('UPTIMEWATCH HEARTBEAT RECOVERY', $this->sentTelegramMessages[1]['text']);

        $this->assertSame(
            4,
            NotificationLog::query()->where('heartbeat_monitor_id', $id)->where('status', NotificationLog::STATUS_SENT)->count(),
        );
    }

    public function test_paused_monitor_is_not_marked_overdue_by_scheduler(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 08:00:00', 'UTC'));
        Sanctum::actingAs($this->admin);

        $create = $this->postJson('/api/v1/heartbeats', [
            'name' => 'Maintenance Job',
            'expected_interval_minutes' => 5,
            'grace_period_minutes' => 1,
        ])->assertCreated();

        $token = (string) $create->json('setup.token');
        $id = (int) $create->json('data.id');

        $this->postJson("/api/v1/heartbeat/{$token}")->assertOk();
        $this->patchJson("/api/v1/heartbeats/{$id}/pause")->assertOk();

        // Advance well past deadline
        Carbon::setTestNow(Carbon::parse('2026-12-27 12:00:00', 'UTC'));
        $this->artisan('uptimewatch:check-heartbeats')->assertSuccessful();

        $this->assertDatabaseCount('incidents', 0);

        // Resume resets next_expected_at from now() + interval so it does not falsely alert immediately
        $this->patchJson("/api/v1/heartbeats/{$id}/resume")
            ->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.next_expected_at', '2026-12-27T12:05:00.000000Z');

        $this->artisan('uptimewatch:check-heartbeats')->assertSuccessful();
        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_token_regeneration_immediately_revokes_previous_token(): void
    {
        Sanctum::actingAs($this->admin);

        $create = $this->postJson('/api/v1/heartbeats', [
            'name' => 'Token Rotation Test',
            'expected_interval_minutes' => 60,
            'grace_period_minutes' => 5,
        ])->assertCreated();

        $oldToken = (string) $create->json('setup.token');
        $id = (int) $create->json('data.id');

        $this->postJson("/api/v1/heartbeat/{$oldToken}")->assertOk();

        $regen = $this->postJson("/api/v1/heartbeats/{$id}/regenerate-token")
            ->assertOk()
            ->assertJsonStructure(['setup' => ['token', 'endpoint_path', 'endpoint_url']]);

        $newToken = (string) $regen->json('setup.token');
        $this->assertNotSame($oldToken, $newToken);

        // Old token fails immediately
        $this->postJson("/api/v1/heartbeat/{$oldToken}")->assertNotFound();

        // New token works immediately
        $this->postJson("/api/v1/heartbeat/{$newToken}")->assertOk();
    }

    public function test_search_status_filter_update_and_secret_redaction(): void
    {
        Sanctum::actingAs($this->admin);

        $hb1 = HeartbeatMonitor::factory()->healthy()->create(['name' => 'Alpha Nightly Sync']);
        HeartbeatMonitor::factory()->down()->create(['name' => 'Beta Queue Worker']);
        HeartbeatMonitor::factory()->paused()->create(['name' => 'Gamma Paused Task']);

        $this->getJson('/api/v1/heartbeats?search=Alpha')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Alpha Nightly Sync')
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.healthy', 1)
            ->assertJsonPath('summary.down', 1)
            ->assertJsonPath('summary.paused', 1);

        $this->getJson('/api/v1/heartbeats?status=down')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Beta Queue Worker');

        $this->putJson("/api/v1/heartbeats/{$hb1->id}", [
            'name' => 'Alpha Nightly Sync v2',
            'description' => 'Updated schedule',
            'expected_interval_minutes' => 120,
            'grace_period_minutes' => 10,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Alpha Nightly Sync v2')
            ->assertJsonPath('data.expected_interval_minutes', 120)
            ->assertJsonPath('data.grace_period_minutes', 10);

        // Verify SecretRedactor redacts raw heartbeat tokens & URLs
        $rawToken = app(HeartbeatTokenService::class)->generateToken()['plain'];
        $redacted = SecretRedactor::sanitize("POST https://uptime.example.com/api/v1/heartbeat/{$rawToken} failed with {$rawToken}");
        $this->assertNotNull($redacted);
        $this->assertStringNotContainsString($rawToken, $redacted);
    }

    public function test_dashboard_incidents_reports_and_public_status_page_integrate_heartbeats_safely(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 14:00:00', 'UTC'));
        Sanctum::actingAs($this->admin);

        $create = $this->postJson('/api/v1/heartbeats', [
            'name' => 'Daily Settlement Job',
            'expected_interval_minutes' => 30,
            'grace_period_minutes' => 5,
        ])->assertCreated();

        $token = (string) $create->json('setup.token');
        $hbId = (int) $create->json('data.id');

        // Send a ping so it is healthy
        $this->postJson("/api/v1/heartbeat/{$token}")->assertOk();

        // Dashboard overview reflects heartbeat summary & activity
        $this->getJson('/api/v1/dashboard/overview?range=24h')
            ->assertOk()
            ->assertJsonPath('heartbeats.total', 1)
            ->assertJsonPath('heartbeats.healthy', 1)
            ->assertJsonPath('heartbeats.down', 0);

        // Reports overview includes heartbeat analytics
        $this->getJson('/api/v1/reports/overview?range=24h')
            ->assertOk()
            ->assertJsonPath('data.heartbeats.total_monitors', 1)
            ->assertJsonPath('data.heartbeats.events_received', 1)
            ->assertJsonPath('data.heartbeats.availability_percent', 100);

        // Create a published public status page and assign the heartbeat monitor
        $page = StatusPage::query()->create([
            'name' => 'Core Jobs Status',
            'slug' => 'core-jobs-status',
            'is_published' => true,
            'is_public' => true,
        ]);
        $group = $page->groups()->create(['name' => 'Background Jobs', 'is_visible' => true]);

        $this->postJson("/api/v1/status-pages/{$page->id}/groups/{$group->id}/services", [
            'heartbeat_monitor_id' => $hbId,
            'display_name' => 'Settlement Pipeline',
            'is_visible' => true,
        ])->assertCreated();

        // Public status page shows Operational and NEVER leaks token/hash/prefix
        $publicRes = $this->getJson('/api/v1/public/status-pages/core-jobs-status')
            ->assertOk()
            ->assertJsonPath('data.overall.status', 'operational')
            ->assertJsonPath('data.service_groups.0.services.0.name', 'Settlement Pipeline')
            ->assertJsonPath('data.service_groups.0.services.0.service_type', 'heartbeat')
            ->assertJsonPath('data.service_groups.0.services.0.status', 'operational');

        $hbRecord = HeartbeatMonitor::query()->findOrFail($hbId);
        $this->assertStringNotContainsString($token, $publicRes->getContent());
        $this->assertStringNotContainsString($hbRecord->token_hash, $publicRes->getContent());
        $this->assertStringNotContainsString($hbRecord->token_prefix, $publicRes->getContent());

        // Simulate missed heartbeat -> status page flips to Major Outage and Incidents API lists heartbeat incident
        Carbon::setTestNow(Carbon::parse('2026-12-27 14:40:00', 'UTC'));
        $this->artisan('uptimewatch:check-heartbeats')->assertSuccessful();

        $this->getJson('/api/v1/incidents?source_type=heartbeat')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.source_type', 'heartbeat')
            ->assertJsonPath('data.0.heartbeat_monitor.name', 'Daily Settlement Job');

        $this->getJson('/api/v1/public/status-pages/core-jobs-status')
            ->assertOk()
            ->assertJsonPath('data.overall.status', 'major_outage')
            ->assertJsonPath('data.service_groups.0.services.0.status', 'major_outage');
    }

    public function test_public_heartbeat_endpoint_enforces_rate_limiting(): void
    {
        RateLimiter::clear('hb-token:'.hash('sha256', 'uwhb_'.str_repeat('b', 48)));
        $token = 'uwhb_'.str_repeat('b', 48);

        for ($i = 0; $i < 60; $i++) {
            $this->postJson("/api/v1/heartbeat/{$token}")->assertNotFound();
        }

        $this->postJson("/api/v1/heartbeat/{$token}")
            ->assertStatus(429)
            ->assertJsonPath('message', 'Too many heartbeat requests. Please slow down.');
    }
}
