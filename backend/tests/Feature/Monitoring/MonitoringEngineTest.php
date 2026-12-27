<?php

namespace Tests\Feature\Monitoring;

use App\Jobs\CheckMonitorJob;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Services\Monitoring\DnsResolver;
use App\Services\Monitoring\HttpProbeClient;
use App\Services\Monitoring\HttpProbeResult;
use App\Services\Monitoring\MonitorCheckService;
use App\Services\Monitoring\MonitorSchedulerService;
use App\Services\Monitoring\ValidatedEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MonitoringEngineTest extends TestCase
{
    use RefreshDatabase;

    private function bindPublicDns(string $resolvedIp = '93.184.216.34'): void
    {
        $this->app->bind(DnsResolver::class, fn () => new class($resolvedIp) implements DnsResolver
        {
            public function __construct(private readonly string $ip) {}

            public function resolveIps(string $hostname): array
            {
                return [$this->ip];
            }
        });
    }

    private function bindProbeResult(HttpProbeResult $result, ?array &$capturedEndpoints = null): void
    {
        $this->app->bind(HttpProbeClient::class, function () use ($result, &$capturedEndpoints) {
            return new class($result, $capturedEndpoints) implements HttpProbeClient
            {
                public function __construct(
                    private readonly HttpProbeResult $result,
                    private ?array &$captured,
                ) {}

                public function probe(ValidatedEndpoint $endpoint, int $timeoutSeconds): HttpProbeResult
                {
                    if (is_array($this->captured)) {
                        $this->captured[] = $endpoint;
                    }

                    return $this->result;
                }
            };
        });
    }

    public function test_successful_http_check_records_history_pins_ip_and_updates_monitor(): void
    {
        $this->bindPublicDns('93.184.216.34');
        $captured = [];
        $this->bindProbeResult(HttpProbeResult::response(200, 128), $captured);

        $monitor = Monitor::factory()->create([
            'url' => 'https://example.com',
            'check_interval' => 5,
            'expected_status_codes' => ['200-399'],
            'is_active' => true,
        ]);

        $check = app(MonitorCheckService::class)->execute($monitor->id);

        $this->assertNotNull($check);
        $this->assertSame(MonitorCheck::STATUS_UP, $check->status);
        $this->assertSame(200, $check->http_status_code);
        $this->assertSame(128, $check->response_time_ms);
        $this->assertNull($check->error_message);

        $this->assertCount(1, $captured);
        $this->assertSame('example.com', $captured[0]->host);
        $this->assertSame('93.184.216.34', $captured[0]->pinnedIp);
        $this->assertSame(443, $captured[0]->port);

        $fresh = $monitor->fresh();
        $this->assertSame(Monitor::STATUS_UP, $fresh->current_status);
        $this->assertSame(0, $fresh->consecutive_failures);
        $this->assertSame(128, $fresh->last_response_time_ms);
        $this->assertSame(200, $fresh->last_http_status);
        $this->assertNull($fresh->last_error);
        $this->assertNotNull($fresh->last_checked_at);
        $this->assertNotNull($fresh->next_check_at);
        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_redirect_response_is_evaluated_against_expected_status_codes_without_auto_following(): void
    {
        $this->bindPublicDns();
        $this->bindProbeResult(HttpProbeResult::response(302, 75));

        $defaultMonitor = Monitor::factory()->create([
            'url' => 'https://example.com',
            'expected_status_codes' => ['200-399'],
        ]);

        $strictMonitor = Monitor::factory()->create([
            'url' => 'https://strict.example.com',
            'expected_status_codes' => ['200-299'],
        ]);

        $service = app(MonitorCheckService::class);
        $defaultCheck = $service->execute($defaultMonitor->id);
        $strictCheck = $service->execute($strictMonitor->id);

        $this->assertSame(MonitorCheck::STATUS_UP, $defaultCheck->status);
        $this->assertSame(302, $defaultCheck->http_status_code);

        $this->assertSame(MonitorCheck::STATUS_DOWN, $strictCheck->status);
        $this->assertSame(302, $strictCheck->http_status_code);
        $this->assertStringContainsString('Unexpected HTTP status code 302', (string) $strictCheck->error_message);
    }

    public function test_unexpected_status_connection_failure_timeout_and_dns_failure_record_failed_checks(): void
    {
        $monitor = Monitor::factory()->create(['url' => 'https://example.com']);

        // 1. Unexpected HTTP 503
        $this->bindPublicDns();
        $this->bindProbeResult(HttpProbeResult::response(503, 210));
        $statusCheck = app(MonitorCheckService::class)->execute($monitor->id);
        $this->assertSame(MonitorCheck::STATUS_DOWN, $statusCheck->status);
        $this->assertSame(503, $statusCheck->http_status_code);

        // 2. Timeout
        $this->bindProbeResult(HttpProbeResult::failed('Connection timed out after 15s.', 15000));
        $timeoutCheck = app(MonitorCheckService::class)->execute($monitor->id);
        $this->assertSame(MonitorCheck::STATUS_DOWN, $timeoutCheck->status);
        $this->assertNull($timeoutCheck->http_status_code);
        $this->assertStringContainsString('timed out', (string) $timeoutCheck->error_message);

        // 3. Connection failure
        $this->bindProbeResult(HttpProbeResult::failed('Unable to establish TCP connection to remote host.'));
        $connCheck = app(MonitorCheckService::class)->execute($monitor->id);
        $this->assertSame(MonitorCheck::STATUS_DOWN, $connCheck->status);
        $this->assertStringContainsString('TCP connection', (string) $connCheck->error_message);

        // 4. DNS failure
        $this->app->bind(DnsResolver::class, fn () => new class implements DnsResolver
        {
            public function resolveIps(string $hostname): array
            {
                return [];
            }
        });
        $dnsCheck = app(MonitorCheckService::class)->execute($monitor->id);
        $this->assertSame(MonitorCheck::STATUS_DOWN, $dnsCheck->status);
        $this->assertStringContainsString('DNS', (string) $dnsCheck->error_message);
    }

    public function test_dns_rebinding_to_private_or_metadata_ip_is_blocked_before_http_probe(): void
    {
        $probeCalled = false;

        $this->app->bind(DnsResolver::class, fn () => new class implements DnsResolver
        {
            public function resolveIps(string $hostname): array
            {
                return ['169.254.169.254'];
            }
        });

        $this->app->bind(HttpProbeClient::class, function () use (&$probeCalled) {
            return new class($probeCalled) implements HttpProbeClient
            {
                public function __construct(private bool &$called) {}

                public function probe(ValidatedEndpoint $endpoint, int $timeoutSeconds): HttpProbeResult
                {
                    $this->called = true;

                    return HttpProbeResult::response(200, 10);
                }
            };
        });

        $monitor = Monitor::factory()->create(['url' => 'https://rebind.example.com']);

        $check = app(MonitorCheckService::class)->execute($monitor->id);

        $this->assertFalse($probeCalled, 'HTTP probe must never be invoked when DNS rebinds to a private/metadata IP.');
        $this->assertSame(MonitorCheck::STATUS_DOWN, $check->status);
        $this->assertStringContainsString('private, loopback, or reserved IP', (string) $check->error_message);
    }

    public function test_two_consecutive_failures_open_single_incident_and_recovery_resolves_it(): void
    {
        $this->bindPublicDns();

        $monitor = Monitor::factory()->create([
            'name' => 'Checkout API',
            'url' => 'https://checkout.example.com',
            'current_status' => Monitor::STATUS_UP,
        ]);

        // 1st failed check: increment failure counter only, do NOT mark down or open incident
        $this->bindProbeResult(HttpProbeResult::response(502, 180));
        app(MonitorCheckService::class)->execute($monitor->id);

        $monitor->refresh();
        $this->assertSame(1, $monitor->consecutive_failures);
        $this->assertSame(Monitor::STATUS_UP, $monitor->current_status);
        $this->assertDatabaseCount('incidents', 0);

        // 2nd consecutive failed check: mark DOWN and open 1 incident
        $this->travel(5)->minutes();
        app(MonitorCheckService::class)->execute($monitor->id);

        $monitor->refresh();
        $this->assertSame(2, $monitor->consecutive_failures);
        $this->assertSame(Monitor::STATUS_DOWN, $monitor->current_status);
        $this->assertDatabaseCount('incidents', 1);

        $incident = Incident::query()->firstOrFail();
        $originalStartedAt = $incident->started_at->copy();
        $this->assertSame(Incident::STATUS_OPEN, $incident->status);
        $this->assertSame('Checkout API is down', $incident->title);
        $this->assertNull($incident->resolved_at);

        // 3rd consecutive failed check: keep the SAME incident open (no duplicate)
        $this->travel(5)->minutes();
        app(MonitorCheckService::class)->execute($monitor->id);

        $monitor->refresh();
        $this->assertSame(3, $monitor->consecutive_failures);
        $this->assertDatabaseCount('incidents', 1);

        // Successful check: mark UP, reset consecutive_failures, resolve incident preserving started_at
        $this->travel(5)->minutes();
        $this->bindProbeResult(HttpProbeResult::response(200, 95));
        app(MonitorCheckService::class)->execute($monitor->id);

        $monitor->refresh();
        $incident->refresh();
        $this->assertSame(Monitor::STATUS_UP, $monitor->current_status);
        $this->assertSame(0, $monitor->consecutive_failures);
        $this->assertSame(Incident::STATUS_RESOLVED, $incident->status);
        $this->assertNotNull($incident->resolved_at);
        $this->assertTrue($incident->started_at->equalTo($originalStartedAt));
        $this->assertGreaterThanOrEqual(600, $incident->durationSeconds());

        // Another successful check: idempotent, no extra incidents created
        $this->travel(5)->minutes();
        app(MonitorCheckService::class)->execute($monitor->id);
        $this->assertDatabaseCount('incidents', 1);
    }

    public function test_scheduler_dispatches_only_due_active_monitors_and_prevents_duplicates(): void
    {
        Queue::fake();

        $dueNow = Monitor::factory()->create([
            'is_active' => true,
            'next_check_at' => now()->subMinute(),
        ]);

        $neverScheduled = Monitor::factory()->create([
            'is_active' => true,
            'next_check_at' => null,
        ]);

        $futureMonitor = Monitor::factory()->create([
            'is_active' => true,
            'next_check_at' => now()->addMinutes(5),
        ]);

        $pausedMonitor = Monitor::factory()->paused()->create([
            'next_check_at' => now()->subMinutes(5),
        ]);

        $scheduler = app(MonitorSchedulerService::class);
        $dispatchedFirst = $scheduler->dispatchDueMonitors();

        $this->assertSame(2, $dispatchedFirst);
        Queue::assertPushed(CheckMonitorJob::class, 2);
        Queue::assertPushed(CheckMonitorJob::class, fn (CheckMonitorJob $job) => $job->monitorId === $dueNow->id);
        Queue::assertPushed(CheckMonitorJob::class, fn (CheckMonitorJob $job) => $job->monitorId === $neverScheduled->id);
        Queue::assertNotPushed(CheckMonitorJob::class, fn (CheckMonitorJob $job) => $job->monitorId === $futureMonitor->id);
        Queue::assertNotPushed(CheckMonitorJob::class, fn (CheckMonitorJob $job) => $job->monitorId === $pausedMonitor->id);

        // Running scheduler again immediately must NOT dispatch duplicate jobs while already claimed
        $dispatchedSecond = $scheduler->dispatchDueMonitors();
        $this->assertSame(0, $dispatchedSecond);
        Queue::assertPushed(CheckMonitorJob::class, 2);
    }

    public function test_artisan_dispatch_checks_command_succeeds(): void
    {
        Queue::fake();

        Monitor::factory()->create([
            'is_active' => true,
            'next_check_at' => now()->subMinute(),
        ]);

        $this->artisan('uptimewatch:dispatch-checks')
            ->expectsOutputToContain('Dispatched 1 monitor check job.')
            ->assertExitCode(0);

        Queue::assertPushed(CheckMonitorJob::class, 1);
    }
}
