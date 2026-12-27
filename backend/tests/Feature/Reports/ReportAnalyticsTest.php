<?php

namespace Tests\Feature\Reports;

use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\User;
use App\Services\Monitoring\DnsResolver;
use App\Services\Reports\CsvCellSanitizer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportAnalyticsTest extends TestCase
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

        // Mock DNS for monitor creation tests
        $this->app->bind(DnsResolver::class, static fn () => new class implements DnsResolver
        {
            public function resolveIps(string $hostname): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    public function test_all_report_and_export_endpoints_require_authentication(): void
    {
        $monitor = Monitor::factory()->create();

        $this->getJson('/api/v1/reports/overview')->assertUnauthorized();
        $this->getJson('/api/v1/reports/uptime')->assertUnauthorized();
        $this->getJson('/api/v1/reports/response-times')->assertUnauthorized();
        $this->getJson('/api/v1/reports/incidents')->assertUnauthorized();
        $this->getJson("/api/v1/reports/monitors/{$monitor->id}")->assertUnauthorized();
        $this->getJson('/api/v1/reports/sla')->assertUnauthorized();
        $this->putJson('/api/v1/reports/sla', ['global_sla_target_percent' => 99.9])->assertUnauthorized();
        $this->getJson('/api/v1/reports/availability-trends')->assertUnauthorized();
        $this->get('/api/v1/reports/export/pdf')->assertUnauthorized();
        $this->get('/api/v1/reports/export/csv')->assertUnauthorized();
    }

    public function test_empty_dataset_never_fabricates_100_percent_uptime(): void
    {
        Monitor::factory()->create(['name' => 'Unchecked Site', 'is_active' => true]);

        $response = $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/overview?range=30d')
            ->assertOk();

        $response
            ->assertJsonPath('data.summary.overall_uptime_percent', null)
            ->assertJsonPath('data.summary.total_checks', 0)
            ->assertJsonPath('data.summary.average_response_time_ms', null)
            ->assertJsonPath('data.response_times.median_ms', null)
            ->assertJsonPath('data.response_times.p95_ms', null)
            ->assertJsonPath('data.response_times.p99_ms', null)
            ->assertJsonPath('data.sla.status', 'insufficient_data')
            ->assertJsonPath('data.sla.achieved', false)
            ->assertJsonPath('data.sla.actual_availability_percent', null)
            ->assertJsonPath('data.trends.uptime', [])
            ->assertJsonPath('data.trends.response_times', []);

        // No-data PDF and CSV still generate cleanly
        $pdfResponse = $this->actingAs($this->admin)->get('/api/v1/reports/export/pdf?range=30d');
        $pdfResponse->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());

        $csvResponse = $this->actingAs($this->admin)->get('/api/v1/reports/export/csv?range=30d&type=uptime');
        $csvResponse->assertOk();
        $this->assertStringContainsString('Unchecked Site', $csvResponse->streamedContent());
    }

    public function test_uptime_calculation_is_consistent_with_dashboard_and_respects_date_boundaries(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 12:00:00', 'UTC'));

        $monitor = Monitor::factory()->create([
            'name' => 'Primary Web',
            'is_active' => true,
            'current_status' => Monitor::STATUS_UP,
        ]);

        // 3 UP + 1 DOWN inside last 24h => 75%
        MonitorCheck::factory()->create([
            'monitor_id' => $monitor->id,
            'status' => MonitorCheck::STATUS_UP,
            'response_time_ms' => 100,
            'checked_at' => now()->subHours(20),
        ]);
        MonitorCheck::factory()->create([
            'monitor_id' => $monitor->id,
            'status' => MonitorCheck::STATUS_UP,
            'response_time_ms' => 120,
            'checked_at' => now()->subHours(10),
        ]);
        MonitorCheck::factory()->create([
            'monitor_id' => $monitor->id,
            'status' => MonitorCheck::STATUS_UP,
            'response_time_ms' => 140,
            'checked_at' => now()->subHours(2),
        ]);
        MonitorCheck::factory()->create([
            'monitor_id' => $monitor->id,
            'status' => MonitorCheck::STATUS_DOWN,
            'response_time_ms' => null,
            'http_status_code' => 503,
            'checked_at' => now()->subHour(),
        ]);

        // Check OUTSIDE last 24h (25 hours ago) — must be excluded from 24h report
        MonitorCheck::factory()->create([
            'monitor_id' => $monitor->id,
            'status' => MonitorCheck::STATUS_DOWN,
            'response_time_ms' => null,
            'checked_at' => now()->subHours(25),
        ]);

        $report = $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/overview?range=24h')
            ->assertOk()
            ->json('data');

        $dashboard = $this->actingAs($this->admin)
            ->getJson('/api/v1/dashboard/overview?range=24h')
            ->assertOk()
            ->json();

        $this->assertEquals(75.0, $report['summary']['overall_uptime_percent']);
        $this->assertEquals($dashboard['summary']['overallUptimePercent'], $report['summary']['overall_uptime_percent']);
        $this->assertSame(4, $report['summary']['total_checks']);
        $this->assertSame(3, $report['summary']['successful_checks']);
        $this->assertSame(1, $report['summary']['failed_checks']);
        $this->assertSame('hourly', $report['trends']['granularity']);

        Carbon::setTestNow();
    }

    public function test_date_range_validation_rejects_inverted_and_excessively_large_ranges(): void
    {
        // Inverted dates
        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/overview?range=custom&from=2026-12-20&to=2026-12-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['range']);

        // Exceeds 366 days max
        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/overview?range=custom&from=2024-01-01&to=2026-12-27')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['range']);

        // Valid custom inclusive range (single day)
        $monitor = Monitor::factory()->create();
        MonitorCheck::factory()->create([
            'monitor_id' => $monitor->id,
            'status' => MonitorCheck::STATUS_UP,
            'response_time_ms' => 210,
            'checked_at' => Carbon::parse('2026-12-15 23:59:59', 'UTC'),
        ]);
        MonitorCheck::factory()->create([
            'monitor_id' => $monitor->id,
            'status' => MonitorCheck::STATUS_DOWN,
            'checked_at' => Carbon::parse('2026-12-16 00:00:00', 'UTC'),
        ]);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/overview?range=custom&from=2026-12-15&to=2026-12-15')
            ->assertOk()
            ->assertJsonPath('data.summary.total_checks', 1)
            ->assertJsonPath('data.summary.overall_uptime_percent', 100);
    }

    public function test_response_time_percentiles_and_previous_period_comparison(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 12:00:00', 'UTC'));

        $monitor = Monitor::factory()->create(['name' => 'API Server']);

        // 20 samples in current 7d window: 100, 110, 120, ..., 290
        for ($i = 0; $i < 20; $i++) {
            MonitorCheck::factory()->create([
                'monitor_id' => $monitor->id,
                'status' => MonitorCheck::STATUS_UP,
                'response_time_ms' => 100 + ($i * 10),
                'checked_at' => now()->subDays(3)->addMinutes($i * 5),
            ]);
        }

        // Previous 7d window (days 8..14 ago): average = 300ms
        MonitorCheck::factory()->create([
            'monitor_id' => $monitor->id,
            'status' => MonitorCheck::STATUS_UP,
            'response_time_ms' => 300,
            'checked_at' => now()->subDays(10),
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/response-times?range=7d')
            ->assertOk()
            ->json('data.metrics');

        $this->assertSame(20, $data['sample_count']);
        $this->assertSame(195, $data['average_ms']);
        $this->assertSame(100, $data['min_ms']);
        $this->assertSame(290, $data['max_ms']);
        $this->assertSame(190, $data['median_ms']); // ceil(0.50 * 20) - 1 = 9 -> 190
        $this->assertSame(280, $data['p95_ms']);    // ceil(0.95 * 20) - 1 = 18 -> 280
        $this->assertSame(290, $data['p99_ms']);    // ceil(0.99 * 20) - 1 = 19 -> 290
        $this->assertSame(300, $data['comparison']['previous_average_ms']);
        $this->assertSame(-105, $data['comparison']['delta_ms']);
        $this->assertSame('improved', $data['comparison']['direction']);

        // Insufficient samples for P95/P99 when filtering a monitor with only 3 samples
        $smallMonitor = Monitor::factory()->create(['name' => 'Small Site']);
        for ($i = 0; $i < 3; $i++) {
            MonitorCheck::factory()->create([
                'monitor_id' => $smallMonitor->id,
                'status' => MonitorCheck::STATUS_UP,
                'response_time_ms' => 50 + ($i * 25),
                'checked_at' => now()->subHours(5 + $i),
            ]);
        }

        $smallData = $this->actingAs($this->admin)
            ->getJson("/api/v1/reports/response-times?range=7d&monitor_id={$smallMonitor->id}")
            ->assertOk()
            ->json('data.metrics');

        $this->assertSame(3, $smallData['sample_count']);
        $this->assertSame(75, $smallData['median_ms']);
        $this->assertNull($smallData['p95_ms']);
        $this->assertNull($smallData['p99_ms']);

        Carbon::setTestNow();
    }

    public function test_incident_analytics_computes_resolved_and_ongoing_durations_accurately(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 12:00:00', 'UTC'));

        $flaky = Monitor::factory()->create(['name' => 'Flaky Service']);
        $healthy = Monitor::factory()->create(['name' => 'Healthy Service']);

        // Resolved incident: 10 minutes (600s)
        Incident::factory()->create([
            'monitor_id' => $flaky->id,
            'title' => 'Flaky Service is down',
            'status' => Incident::STATUS_RESOLVED,
            'started_at' => now()->subHours(6),
            'resolved_at' => now()->subHours(6)->addMinutes(10),
        ]);

        // Ongoing incident: started 20 minutes ago (1200s up to evaluation time)
        Incident::factory()->create([
            'monitor_id' => $flaky->id,
            'title' => 'Flaky Service is down again',
            'status' => Incident::STATUS_OPEN,
            'started_at' => now()->subMinutes(20),
            'resolved_at' => null,
        ]);

        // Failed checks for highest-failure ranking
        MonitorCheck::factory()->count(4)->create([
            'monitor_id' => $flaky->id,
            'status' => MonitorCheck::STATUS_DOWN,
            'checked_at' => now()->subMinutes(15),
        ]);
        MonitorCheck::factory()->create([
            'monitor_id' => $healthy->id,
            'status' => MonitorCheck::STATUS_UP,
            'response_time_ms' => 90,
            'checked_at' => now()->subMinutes(5),
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/incidents?range=24h')
            ->assertOk()
            ->json('data');

        $this->assertSame(2, $data['summary']['total_incidents']);
        $this->assertSame(1, $data['summary']['open_incidents']);
        $this->assertSame(1, $data['summary']['resolved_incidents']);
        $this->assertSame(1800, $data['summary']['total_downtime_seconds']);
        $this->assertSame(900, $data['summary']['average_downtime_seconds']);
        $this->assertSame(1200, $data['summary']['longest_downtime_seconds']);
        $this->assertSame($flaky->id, $data['summary']['most_unreliable_monitors'][0]['monitor_id']);
        $this->assertSame($flaky->id, $data['summary']['highest_failure_monitors'][0]['monitor_id']);
        $this->assertCount(2, $data['incidents']);

        Carbon::setTestNow();
    }

    public function test_sla_tracking_validation_achieved_missed_and_downtime_budgets(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 12:00:00', 'UTC'));

        // Reject invalid global SLA targets
        $this->actingAs($this->admin)
            ->putJson('/api/v1/reports/sla', ['global_sla_target_percent' => 101])
            ->assertUnprocessable();

        $this->actingAs($this->admin)
            ->putJson('/api/v1/reports/sla', ['global_sla_target_percent' => 40])
            ->assertUnprocessable();

        // Update global SLA target to 99.5%
        $this->actingAs($this->admin)
            ->putJson('/api/v1/reports/sla', ['global_sla_target_percent' => 99.5])
            ->assertOk()
            ->assertJsonPath('data.global_sla_target_percent', 99.5);

        // Create monitor with custom per-monitor SLA target (99.9%)
        $strictMonitorResponse = $this->actingAs($this->admin)
            ->postJson('/api/v1/monitors', [
                'name' => 'Strict SLA Monitor',
                'url' => 'https://example.com',
                'check_interval' => 5,
                'timeout' => 15,
                'expected_status_codes' => ['200-399'],
                'sla_target_percent' => 99.9,
            ])
            ->assertCreated();

        $strictMonitorId = (int) $strictMonitorResponse->json('data.id');
        $this->assertEquals(99.9, $strictMonitorResponse->json('data.sla_target_percent'));

        // 100 checks: 99 UP, 1 DOWN => 99.0% availability (misses 99.9% target!)
        MonitorCheck::factory()->count(99)->create([
            'monitor_id' => $strictMonitorId,
            'status' => MonitorCheck::STATUS_UP,
            'response_time_ms' => 110,
            'checked_at' => now()->subHours(5),
        ]);
        MonitorCheck::factory()->create([
            'monitor_id' => $strictMonitorId,
            'status' => MonitorCheck::STATUS_DOWN,
            'checked_at' => now()->subHours(2),
        ]);

        // 300 seconds outage in 24h window (86401s): allowed at 99.9% = floor(86401 * 0.001) = 86s -> remaining = -214s
        Incident::factory()->create([
            'monitor_id' => $strictMonitorId,
            'status' => Incident::STATUS_RESOLVED,
            'started_at' => now()->subHours(2),
            'resolved_at' => now()->subHours(2)->addSeconds(300),
        ]);

        $slaData = $this->actingAs($this->admin)
            ->getJson("/api/v1/reports/sla?range=24h&monitor_id={$strictMonitorId}")
            ->assertOk()
            ->json('data.sla');

        $this->assertEquals(99.5, $slaData['global_target_percent']);
        $this->assertEquals(99.9, $slaData['effective_target_percent']);
        $this->assertEquals(99.0, $slaData['actual_availability_percent']);
        $this->assertSame('missed', $slaData['status']);
        $this->assertFalse($slaData['achieved']);
        $this->assertSame(86, $slaData['allowed_downtime_seconds']);
        $this->assertSame(300, $slaData['actual_downtime_seconds']);
        $this->assertSame(-214, $slaData['remaining_downtime_budget_seconds']);

        // With ad-hoc target 99.0%, it is achieved
        $achieved = $this->actingAs($this->admin)
            ->getJson("/api/v1/reports/sla?range=24h&monitor_id={$strictMonitorId}&sla_target=99")
            ->assertOk()
            ->json('data.sla');

        $this->assertSame('achieved', $achieved['status']);
        $this->assertTrue($achieved['achieved']);

        Carbon::setTestNow();
    }

    public function test_single_monitor_detail_report_and_pdf_export(): void
    {
        $monitor = Monitor::factory()->create([
            'name' => 'Checkout API',
            'url' => 'https://checkout.example.com',
        ]);

        MonitorCheck::factory()->count(5)->create([
            'monitor_id' => $monitor->id,
            'status' => MonitorCheck::STATUS_UP,
            'response_time_ms' => 145,
            'checked_at' => now()->subHours(3),
        ]);

        Incident::factory()->create([
            'monitor_id' => $monitor->id,
            'title' => 'Checkout API timeout',
            'status' => Incident::STATUS_RESOLVED,
            'started_at' => now()->subHours(4),
            'resolved_at' => now()->subHours(4)->addMinutes(5),
        ]);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/reports/monitors/{$monitor->id}?range=7d")
            ->assertOk()
            ->assertJsonPath('data.monitor.name', 'Checkout API')
            ->assertJsonPath('data.summary.total_checks', 5)
            ->assertJsonPath('data.summary.overall_uptime_percent', 100)
            ->assertJsonPath('data.recent_checks.meta.total', 5)
            ->assertJsonPath('data.incident_history.meta.total', 1);

        // Single-monitor PDF export
        $pdf = $this->actingAs($this->admin)
            ->get("/api/v1/reports/export/pdf?range=7d&monitor_id={$monitor->id}");

        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename="uptimewatch-report-checkout-api-7d-', (string) $pdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_csv_exports_neutralize_formula_injection_and_escape_rfc4180_values(): void
    {
        $this->assertSame("'=CMD|' /C calc'!A0", CsvCellSanitizer::sanitizeCell("=CMD|' /C calc'!A0"));
        $this->assertSame("'+SUM(A1:A2)", CsvCellSanitizer::sanitizeCell('+SUM(A1:A2)'));
        $this->assertSame("'-2+3", CsvCellSanitizer::sanitizeCell('-2+3'));
        $this->assertSame("'@SUM(1+1)", CsvCellSanitizer::sanitizeCell('@SUM(1+1)'));
        $this->assertSame("' =HYPERLINK(\"http://evil\")", CsvCellSanitizer::sanitizeCell(' =HYPERLINK("http://evil")'));
        $this->assertSame('Safe Monitor, "Quoted"', CsvCellSanitizer::sanitizeCell('Safe Monitor, "Quoted"'));

        $monitor = Monitor::factory()->create([
            'name' => '=HYPERLINK("https://evil.test"), "Prod"',
            'url' => 'https://example.com',
        ]);

        MonitorCheck::factory()->create([
            'monitor_id' => $monitor->id,
            'status' => MonitorCheck::STATUS_DOWN,
            'http_status_code' => 500,
            'response_time_ms' => 250,
            'error_message' => '+1+1 error, "quoted"',
            'checked_at' => now()->subHour(),
        ]);

        Incident::factory()->create([
            'monitor_id' => $monitor->id,
            'title' => '@SUM(A1) Outage',
            'status' => Incident::STATUS_OPEN,
            'started_at' => now()->subMinutes(30),
            'resolved_at' => null,
        ]);

        foreach (['monitors', 'uptime', 'checks', 'incidents', 'response_times'] as $type) {
            $response = $this->actingAs($this->admin)
                ->get("/api/v1/reports/export/csv?range=7d&type={$type}");

            $response->assertOk();
            $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
            $content = $response->streamedContent();
            $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

            if ($type === 'checks') {
                $this->assertStringContainsString("'=HYPERLINK(\"\"https://evil.test\"\"), \"\"Prod\"\"", $content);
                $this->assertStringContainsString("'+1+1 error, \"\"quoted\"\"", $content);
            }

            if ($type === 'incidents') {
                $this->assertStringContainsString("'@SUM(A1) Outage", $content);
            }
        }
    }
}
