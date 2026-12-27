<?php

namespace Tests\Feature\Production;

use App\Console\Commands\DispatchDueMonitorChecksCommand;
use App\Jobs\CheckMonitorJob;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\StatusPage;
use App\Models\StatusPageGroup;
use App\Models\StatusPageService;
use App\Models\User;
use App\Services\Monitoring\DnsResolver;
use App\Services\Monitoring\HttpProbeClient;
use App\Services\Monitoring\HttpProbeResult;
use App\Services\Monitoring\MonitorCheckService;
use App\Services\Monitoring\MonitorUrlValidator;
use App\Services\Monitoring\ValidatedEndpoint;
use App\Services\StatusPages\MaintenanceTimezoneService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
        ]);
    }

    public function test_maintenance_timezone_conversions_across_africa_lagos_london_new_york_and_dubai(): void
    {
        $service = new MaintenanceTimezoneService;

        // Africa/Lagos (UTC+1, no DST): 14:00 WAT -> 13:00 UTC
        $lagos = $service->parseLocalToUtc('2026-06-15T14:00', 'Africa/Lagos');
        $this->assertSame('2026-06-15T13:00:00.000000Z', $lagos['utc']->toISOString());
        $this->assertFalse($lagos['ambiguous']);
        $this->assertStringContainsString('14:00', $service->formatForDisplay($lagos['utc'], 'Africa/Lagos'));
        $this->assertStringContainsString('WAT', $service->formatForDisplay($lagos['utc'], 'Africa/Lagos'));

        // Europe/London standard time (winter, GMT UTC+0): 14:00 GMT -> 14:00 UTC
        $londonWinter = $service->parseLocalToUtc('2026-01-15T14:00', 'Europe/London');
        $this->assertSame('2026-01-15T14:00:00.000000Z', $londonWinter['utc']->toISOString());
        $this->assertStringContainsString('GMT', $service->formatForDisplay($londonWinter['utc'], 'Europe/London'));

        // Europe/London DST (summer, BST UTC+1): 14:00 BST -> 13:00 UTC
        $londonSummer = $service->parseLocalToUtc('2026-07-15T14:00', 'Europe/London');
        $this->assertSame('2026-07-15T13:00:00.000000Z', $londonSummer['utc']->toISOString());
        $this->assertStringContainsString('BST', $service->formatForDisplay($londonSummer['utc'], 'Europe/London'));

        // America/New_York (EDT UTC-4 in July): 09:30 EDT -> 13:30 UTC
        $nySummer = $service->parseLocalToUtc('2026-07-15T09:30', 'America/New_York');
        $this->assertSame('2026-07-15T13:30:00.000000Z', $nySummer['utc']->toISOString());
        $this->assertStringContainsString('EDT', $service->formatForDisplay($nySummer['utc'], 'America/New_York'));

        // Asia/Dubai (UTC+4): 18:00 GST -> 14:00 UTC
        $dubai = $service->parseLocalToUtc('2026-06-15T18:00', 'Asia/Dubai');
        $this->assertSame('2026-06-15T14:00:00.000000Z', $dubai['utc']->toISOString());
    }

    public function test_maintenance_timezone_handles_dst_spring_forward_and_fall_back_safely(): void
    {
        $service = new MaintenanceTimezoneService;

        // Europe/London springs forward on 2026-03-29 at 01:00 -> 02:00 BST; 01:30 does not exist!
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('does not exist');
        $service->parseLocalToUtc('2026-03-29T01:30', 'Europe/London');
    }

    public function test_maintenance_timezone_disambiguates_fall_back_deterministically_and_validates_api(): void
    {
        $service = new MaintenanceTimezoneService;

        // Europe/London falls back on 2026-10-25 at 02:00 BST -> 01:00 GMT; 01:30 occurs twice.
        // Policy: resolve deterministically to the EARLIER (BST, UTC+1) instant = 00:30 UTC.
        $ambiguous = $service->parseLocalToUtc('2026-10-25T01:30', 'Europe/London');
        $this->assertTrue($ambiguous['ambiguous']);
        $this->assertSame('2026-10-25T00:30:00.000000Z', $ambiguous['utc']->toISOString());

        $page = StatusPage::factory()->published()->create(['slug' => 'tz-test']);

        // Reject invalid timezone
        $this->actingAs($this->admin)
            ->postJson("/api/v1/status-pages/{$page->id}/maintenance", [
                'title' => 'Invalid TZ',
                'scheduled_start_at' => '2026-06-15T10:00',
                'scheduled_end_at' => '2026-06-15T12:00',
                'timezone' => 'Mars/Olympus_Mons',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['timezone']);

        // Reject nonexistent DST time via API
        $this->actingAs($this->admin)
            ->postJson("/api/v1/status-pages/{$page->id}/maintenance", [
                'title' => 'DST Gap',
                'scheduled_start_at' => '2026-03-29T01:30',
                'scheduled_end_at' => '2026-03-29T03:00',
                'timezone' => 'Europe/London',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['scheduled_start_at']);

        // Reject start after end
        $this->actingAs($this->admin)
            ->postJson("/api/v1/status-pages/{$page->id}/maintenance", [
                'title' => 'Inverted Window',
                'scheduled_start_at' => '2026-06-15T16:00',
                'scheduled_end_at' => '2026-06-15T14:00',
                'timezone' => 'Africa/Lagos',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['scheduled_end_at']);

        // Create valid Africa/Lagos window and verify stored UTC + displayed WAT
        $created = $this->actingAs($this->admin)
            ->postJson("/api/v1/status-pages/{$page->id}/maintenance", [
                'title' => 'Lagos Network Upgrade',
                'scheduled_start_at' => '2026-06-15T14:00',
                'scheduled_end_at' => '2026-06-15T16:30',
                'timezone' => 'Africa/Lagos',
                'is_public' => true,
            ])
            ->assertCreated();

        $created
            ->assertJsonPath('data.scheduled_start_at', '2026-06-15T13:00:00.000000Z')
            ->assertJsonPath('data.scheduled_end_at', '2026-06-15T15:30:00.000000Z')
            ->assertJsonPath('data.scheduled_start_local', '2026-06-15T14:00')
            ->assertJsonPath('data.scheduled_end_local', '2026-06-15T16:30');
        $this->assertStringContainsString('14:00 WAT', (string) $created->json('data.scheduled_start_display'));
    }

    public function test_security_headers_and_ipv6_ssrf_hardening(): void
    {
        $response = $this->getJson('/api/v1/health')->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $validator = new MonitorUrlValidator(new class implements DnsResolver
        {
            public function resolveIps(string $hostname): array
            {
                return [];
            }
        });

        // IPv6 transition/encapsulation & cloud metadata protections
        $this->assertFalse($validator->isPublicIp('64:ff9b::127.0.0.1'));
        $this->assertFalse($validator->isPublicIp('2002:7f00:0001::1'));
        $this->assertFalse($validator->isPublicIp('2001:0000:4136:e378:8000:63bf:3fff:fdd2'));
        $this->assertFalse($validator->isPublicIp('fec0::1'));
        $this->assertNotNull($validator->validate('http://metadata.azure.com/metadata/instance'));
        $this->assertNotNull($validator->validate('http://instance-data/latest/meta-data/'));
    }

    public function test_readiness_health_endpoint_reports_dependencies_and_scheduler_heartbeat_safely(): void
    {
        Cache::forget(DispatchDueMonitorChecksCommand::HEARTBEAT_CACHE_KEY);

        // Before scheduler runs: database & queue ok, scheduler not_started -> degraded (200)
        $before = $this->getJson('/api/v1/health/ready')->assertOk();
        $before
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.application.status', 'ok')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.queue.status', 'ok')
            ->assertJsonPath('checks.scheduler.status', 'not_started');

        // Confirm zero secrets or paths leaked
        $raw = $before->getContent();
        $this->assertStringNotContainsString('DB_PASSWORD', $raw);
        $this->assertStringNotContainsString('APP_KEY', $raw);
        $this->assertStringNotContainsString(base_path(), $raw);

        // Run scheduler command -> records heartbeat -> readiness becomes ok
        Artisan::call('uptimewatch:dispatch-checks');

        $after = $this->getJson('/api/v1/health/ready')->assertOk();
        $after
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.scheduler.status', 'ok');
        $this->assertNotNull($after->json('checks.scheduler.last_heartbeat_at'));
    }

    public function test_failed_check_job_recovers_dispatch_state_and_deleted_monitor_receives_no_checks(): void
    {
        $monitor = Monitor::factory()->create([
            'is_active' => true,
            'check_dispatched_at' => now(),
        ]);

        // Simulate permanent queue job failure
        $job = new CheckMonitorJob($monitor->id);
        $job->failed(new \RuntimeException('Simulated worker crash with password=supersecret'));

        $monitor->refresh();
        $this->assertNull($monitor->check_dispatched_at);

        // Soft-delete monitor and attempt check -> must not record any check
        $monitor->delete();

        $this->app->bind(DnsResolver::class, static fn () => new class implements DnsResolver
        {
            public function resolveIps(string $hostname): array
            {
                return ['93.184.216.34'];
            }
        });
        $this->app->bind(HttpProbeClient::class, static fn () => new class implements HttpProbeClient
        {
            public function probe(ValidatedEndpoint $endpoint, int $timeoutSeconds): HttpProbeResult
            {
                return HttpProbeResult::response(200, 100);
            }
        });

        $check = app(MonitorCheckService::class)->execute($monitor->id);
        $this->assertNull($check);
        $this->assertSame(0, MonitorCheck::query()->where('monitor_id', $monitor->id)->count());
    }

    public function test_dashboard_and_status_page_listing_avoid_n_plus_one_queries(): void
    {
        $monitors = Monitor::factory()->count(4)->create([
            'is_active' => true,
            'current_status' => Monitor::STATUS_UP,
            'last_checked_at' => now()->subMinute(),
            'last_response_time_ms' => 110,
        ]);

        foreach ($monitors as $m) {
            MonitorCheck::factory()->count(5)->create([
                'monitor_id' => $m->id,
                'status' => MonitorCheck::STATUS_UP,
                'response_time_ms' => 110,
                'checked_at' => now()->subHours(2),
            ]);
        }

        // Create 4 status pages with groups & services
        for ($i = 0; $i < 4; $i++) {
            $page = StatusPage::factory()->published()->create();
            $group = StatusPageGroup::query()->create([
                'status_page_id' => $page->id,
                'name' => "Group {$i}",
                'is_visible' => true,
            ]);
            StatusPageService::query()->create([
                'status_page_id' => $page->id,
                'status_page_group_id' => $group->id,
                'monitor_id' => $monitors[$i]->id,
                'is_visible' => true,
            ]);
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->actingAs($this->admin)->getJson('/api/v1/status-pages')->assertOk();
        $statusPageQueries = count(DB::getQueryLog());

        // With eager loading across 4 status pages, queries remain strictly bounded (<= 10)
        $this->assertLessThanOrEqual(10, $statusPageQueries);

        DB::flushQueryLog();
        $this->actingAs($this->admin)->getJson('/api/v1/dashboard/overview?range=24h')
            ->assertOk()
            ->assertJsonPath('summary.overallUptimePercent', 100);
        $dashboardQueries = count(DB::getQueryLog());

        $this->assertLessThanOrEqual(12, $dashboardQueries);
        DB::disableQueryLog();
    }

    public function test_backup_command_dry_run_succeeds_safely(): void
    {
        $exitCode = Artisan::call('uptimewatch:backup', ['--dry-run' => true]);
        $this->assertSame(0, $exitCode);
    }
}
