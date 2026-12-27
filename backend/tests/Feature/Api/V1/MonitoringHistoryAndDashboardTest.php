<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\CheckMonitorJob;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MonitoringHistoryAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
    }

    public function test_stage5_endpoints_require_authentication(): void
    {
        $monitor = Monitor::factory()->create();
        $incident = Incident::factory()->for($monitor)->create();

        $this->getJson('/api/v1/dashboard/overview')->assertUnauthorized();
        $this->getJson('/api/v1/checks')->assertUnauthorized();
        $this->getJson("/api/v1/monitors/{$monitor->id}/checks")->assertUnauthorized();
        $this->getJson("/api/v1/monitors/{$monitor->id}/incidents")->assertUnauthorized();
        $this->postJson("/api/v1/monitors/{$monitor->id}/check-now")->assertUnauthorized();
        $this->getJson('/api/v1/incidents')->assertUnauthorized();
        $this->getJson("/api/v1/incidents/{$incident->id}")->assertUnauthorized();
    }

    public function test_manual_check_now_queues_job_blocks_duplicates_and_rejects_paused(): void
    {
        Queue::fake();

        $activeMonitor = Monitor::factory()->create(['is_active' => true]);
        $pausedMonitor = Monitor::factory()->paused()->create();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/monitors/{$pausedMonitor->id}/check-now")
            ->assertUnprocessable();

        $queuedResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/monitors/{$activeMonitor->id}/check-now");

        $queuedResponse
            ->assertAccepted()
            ->assertJson([
                'status' => 'queued',
                'monitor_id' => $activeMonitor->id,
            ]);

        Queue::assertPushed(CheckMonitorJob::class, 1);

        // Immediate duplicate manual check returns 409 Conflict
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/monitors/{$activeMonitor->id}/check-now")
            ->assertStatus(409);

        Queue::assertPushed(CheckMonitorJob::class, 1);
    }

    public function test_manual_check_now_is_rate_limited(): void
    {
        Queue::fake();

        $monitor = Monitor::factory()->create(['is_active' => true]);

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            Monitor::query()->whereKey($monitor->id)->update(['check_dispatched_at' => null]);

            $this->actingAs($this->admin, 'sanctum')
                ->postJson("/api/v1/monitors/{$monitor->id}/check-now")
                ->assertAccepted();
        }

        Monitor::query()->whereKey($monitor->id)->update(['check_dispatched_at' => null]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/monitors/{$monitor->id}/check-now")
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }

    public function test_monitor_checks_and_incidents_endpoints_support_pagination_and_filters(): void
    {
        $monitor = Monitor::factory()->create(['name' => 'Primary API']);
        $otherMonitor = Monitor::factory()->create(['name' => 'Secondary Site']);

        MonitorCheck::factory()->for($monitor)->create([
            'status' => MonitorCheck::STATUS_UP,
            'http_status_code' => 200,
            'response_time_ms' => 110,
            'checked_at' => now()->subHours(2),
        ]);
        MonitorCheck::factory()->for($monitor)->down(503, 'Unexpected HTTP status code 503.')->create([
            'checked_at' => now()->subHour(),
        ]);
        MonitorCheck::factory()->for($otherMonitor)->create([
            'checked_at' => now()->subMinutes(30),
        ]);

        $openIncident = Incident::factory()->for($monitor)->create([
            'title' => 'Primary API is down',
            'status' => Incident::STATUS_OPEN,
            'started_at' => now()->subHour(),
        ]);
        Incident::factory()->for($monitor)->resolved()->create([
            'title' => 'Primary API resolved outage',
        ]);

        $checksResponse = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/monitors/{$monitor->id}/checks?status=down&range=24h");

        $checksResponse
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'down')
            ->assertJsonPath('data.0.http_status_code', 503);

        $allChecksResponse = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/checks?per_page=2');

        $allChecksResponse
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3);

        $monitorIncidents = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/monitors/{$monitor->id}/incidents?status=open");

        $monitorIncidents
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $openIncident->id);

        $allIncidents = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/incidents');

        $allIncidents
            ->assertOk()
            ->assertJsonPath('meta.open_incidents', 1)
            ->assertJsonPath('meta.resolved_incidents', 1);

        $detail = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/incidents/{$openIncident->id}");

        $detail
            ->assertOk()
            ->assertJsonPath('data.id', $openIncident->id)
            ->assertJsonPath('data.monitor.name', 'Primary API')
            ->assertJsonStructure(['data', 'checks']);
    }

    public function test_dashboard_overview_computes_real_metrics_and_excludes_paused_and_unchecked_from_operational(): void
    {
        $upMonitor = Monitor::factory()->create([
            'name' => 'Healthy Site',
            'is_active' => true,
            'current_status' => Monitor::STATUS_UP,
            'last_checked_at' => now()->subMinutes(2),
            'last_response_time_ms' => 120,
            'last_http_status' => 200,
        ]);

        $downMonitor = Monitor::factory()->create([
            'name' => 'Broken API',
            'is_active' => true,
            'current_status' => Monitor::STATUS_DOWN,
            'last_checked_at' => now()->subMinute(),
            'last_response_time_ms' => 450,
            'last_http_status' => 500,
        ]);

        Monitor::factory()->create([
            'name' => 'New Unchecked Site',
            'is_active' => true,
            'current_status' => Monitor::STATUS_UNKNOWN,
        ]);

        Monitor::factory()->paused()->create([
            'name' => 'Paused Site',
            'current_status' => Monitor::STATUS_UP,
        ]);

        // 3 up checks + 1 down check = 75.00% real uptime across active monitors
        MonitorCheck::factory()->count(3)->for($upMonitor)->create([
            'status' => MonitorCheck::STATUS_UP,
            'response_time_ms' => 100,
            'checked_at' => now()->subMinutes(10),
        ]);
        MonitorCheck::factory()->for($downMonitor)->down(500, 'Unexpected HTTP status code 500.')->create([
            'response_time_ms' => 400,
            'checked_at' => now()->subMinutes(5),
        ]);

        Incident::factory()->for($downMonitor)->create([
            'title' => 'Broken API is down',
            'status' => Incident::STATUS_OPEN,
            'started_at' => now()->subMinutes(5),
        ]);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/dashboard/overview?range=24h');

        $response
            ->assertOk()
            ->assertJson([
                'range' => '24h',
                'summary' => [
                    'totalMonitors' => 4,
                    'activeMonitors' => 3,
                    'pausedMonitors' => 1,
                    'operational' => 1,
                    'down' => 1,
                    'unknown' => 1,
                    'overallUptimePercent' => 75.0,
                ],
            ]);

        $this->assertNotEmpty($response->json('uptimeHistory'));
        $this->assertNotEmpty($response->json('responseTimeHistory'));
        $this->assertCount(1, $response->json('recentIncidents'));
        $this->assertNotEmpty($response->json('recentActivity'));
    }
}
