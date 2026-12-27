<?php

namespace Tests\Feature\StatusPages;

use App\Models\Incident;
use App\Models\MaintenanceWindow;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\StatusPage;
use App\Models\StatusPageGroup;
use App\Models\StatusPageService;
use App\Models\User;
use App\Services\StatusPages\StatusAggregationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicStatusPagesTest extends TestCase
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

    public function test_admin_endpoints_require_authentication_and_validate_inputs(): void
    {
        $page = StatusPage::factory()->create();

        $this->getJson('/api/v1/status-pages')->assertUnauthorized();
        $this->postJson('/api/v1/status-pages', ['name' => 'Test'])->assertUnauthorized();
        $this->getJson("/api/v1/status-pages/{$page->id}/preview")->assertUnauthorized();
        $this->patchJson("/api/v1/status-pages/{$page->id}/publish")->assertUnauthorized();

        // Create valid status page
        $created = $this->actingAs($this->admin)
            ->postJson('/api/v1/status-pages', [
                'name' => 'Acme Platform',
                'slug' => 'acme-platform',
                'organization_name' => 'Acme Inc.',
                'description' => '<b>Live</b> status <script>alert(1)</script>',
                'brand_primary_color' => '#0f172a',
                'brand_accent_color' => '#10b981',
            ])
            ->assertCreated();

        $created->assertJsonPath('data.slug', 'acme-platform');
        // Stored XSS / HTML stripped
        $this->assertStringNotContainsString('<script>', (string) $created->json('data.description'));

        // Duplicate slug rejected
        $this->actingAs($this->admin)
            ->postJson('/api/v1/status-pages', [
                'name' => 'Acme Clone',
                'slug' => 'acme-platform',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);

        // Reserved slug & invalid hex color rejected
        $this->actingAs($this->admin)
            ->postJson('/api/v1/status-pages', [
                'name' => 'Admin Page',
                'slug' => 'admin',
                'brand_primary_color' => 'red',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug', 'brand_primary_color']);
    }

    public function test_unpublished_and_private_pages_return_404_publicly_while_preview_works_for_admin(): void
    {
        $draft = StatusPage::factory()->create([
            'name' => 'Draft Status',
            'slug' => 'draft-status',
            'is_published' => false,
            'is_public' => true,
        ]);

        $privatePage = StatusPage::factory()->create([
            'name' => 'Private Status',
            'slug' => 'private-status',
            'is_published' => true,
            'is_public' => false,
        ]);

        // Unpublished page returns 404 on every public endpoint
        $this->getJson('/api/v1/public/status-pages/draft-status')->assertNotFound();
        $this->getJson('/api/v1/public/status-pages/draft-status/history')->assertNotFound();
        $this->getJson('/api/v1/public/status-pages/draft-status/incidents')->assertNotFound();
        $this->getJson('/api/v1/public/status-pages/draft-status/maintenance')->assertNotFound();

        // Private page also returns 404 even if published
        $this->getJson('/api/v1/public/status-pages/private-status')->assertNotFound();

        // Admin can preview unpublished page without making it public
        $this->actingAs($this->admin)
            ->getJson("/api/v1/status-pages/{$draft->id}/preview")
            ->assertOk()
            ->assertJsonPath('data.status.page.is_preview', true)
            ->assertJsonPath('data.status.page.slug', 'draft-status');

        $this->getJson('/api/v1/public/status-pages/draft-status')->assertNotFound();

        // Publish -> accessible without authentication; unpublish -> returns 404 again
        $this->actingAs($this->admin)
            ->patchJson("/api/v1/status-pages/{$draft->id}/publish")
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/status-pages/draft-status')
            ->assertOk()
            ->assertJsonPath('data.page.name', 'Draft Status');

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/status-pages/{$draft->id}/unpublish")
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/status-pages/draft-status')->assertNotFound();
    }

    public function test_public_endpoints_only_expose_visible_services_and_never_leak_private_urls_or_internal_errors(): void
    {
        $page = StatusPage::factory()->published()->create(['slug' => 'privacy-check']);
        $group = StatusPageGroup::query()->create([
            'status_page_id' => $page->id,
            'name' => 'Core Services',
            'display_order' => 1,
            'is_visible' => true,
        ]);

        $publicMonitor = Monitor::factory()->create([
            'name' => 'Public API',
            'url' => 'https://internal-secret-backend.example.com/healthz?token=abc',
            'is_active' => true,
            'current_status' => Monitor::STATUS_DOWN,
            'last_checked_at' => now()->subMinute(),
            'last_error' => 'SQLSTATE[HY000] internal db connection leak',
        ]);

        $hiddenMonitor = Monitor::factory()->create([
            'name' => 'Hidden Admin Worker',
            'url' => 'https://hidden-worker.example.com',
            'is_active' => true,
            'current_status' => Monitor::STATUS_UP,
            'last_checked_at' => now()->subMinute(),
        ]);

        $unassignedMonitor = Monitor::factory()->create([
            'name' => 'Unassigned Internal Site',
            'url' => 'https://unassigned.example.com',
            'is_active' => true,
            'current_status' => Monitor::STATUS_UP,
            'last_checked_at' => now()->subMinute(),
        ]);

        StatusPageService::query()->create([
            'status_page_id' => $page->id,
            'status_page_group_id' => $group->id,
            'monitor_id' => $publicMonitor->id,
            'display_name' => 'Customer API',
            'is_visible' => true,
        ]);

        StatusPageService::query()->create([
            'status_page_id' => $page->id,
            'status_page_group_id' => $group->id,
            'monitor_id' => $hiddenMonitor->id,
            'display_name' => 'Hidden Service',
            'is_visible' => false,
        ]);

        // Internal-only incident (must NOT appear publicly)
        Incident::factory()->create([
            'monitor_id' => $publicMonitor->id,
            'title' => 'Internal Crash',
            'description' => 'Private stack trace detail',
            'status' => Incident::STATUS_OPEN,
            'is_public' => false,
        ]);

        // Public incident (must appear with public text only, never internal description)
        Incident::factory()->create([
            'monitor_id' => $publicMonitor->id,
            'title' => 'Internal monitor down',
            'description' => 'cURL error 28: secret upstream timeout',
            'status' => Incident::STATUS_OPEN,
            'is_public' => true,
            'public_title' => 'API Connectivity Issues',
            'public_description' => 'We are investigating elevated API latency.',
        ]);

        $response = $this->getJson('/api/v1/public/status-pages/privacy-check')->assertOk();
        $rawJson = $response->getContent();

        $this->assertStringContainsString('Customer API', $rawJson);
        $this->assertStringContainsString('API Connectivity Issues', $rawJson);
        $this->assertStringNotContainsString('internal-secret-backend.example.com', $rawJson);
        $this->assertStringNotContainsString('SQLSTATE', $rawJson);
        $this->assertStringNotContainsString('Hidden Service', $rawJson);
        $this->assertStringNotContainsString('Unassigned Internal Site', $rawJson);
        $this->assertStringNotContainsString('Internal Crash', $rawJson);
        $this->assertStringNotContainsString('Private stack trace detail', $rawJson);
        $this->assertStringNotContainsString('cURL error 28', $rawJson);
        $this->assertCount(1, $response->json('data.active_incidents'));
    }

    public function test_status_aggregation_rules_are_deterministic_for_all_states(): void
    {
        $aggregator = new StatusAggregationService;

        $upMonitor = new Monitor([
            'is_active' => true,
            'current_status' => Monitor::STATUS_UP,
            'last_checked_at' => now(),
            'last_response_time_ms' => 150,
        ]);

        $slowMonitor = new Monitor([
            'is_active' => true,
            'current_status' => Monitor::STATUS_UP,
            'last_checked_at' => now(),
            'last_response_time_ms' => 3200,
        ]);

        $downMonitor = new Monitor([
            'is_active' => true,
            'current_status' => Monitor::STATUS_DOWN,
            'last_checked_at' => now(),
        ]);

        $pausedMonitor = new Monitor([
            'is_active' => false,
            'current_status' => Monitor::STATUS_DOWN,
            'last_checked_at' => now(),
        ]);

        $uncheckedMonitor = new Monitor([
            'is_active' => true,
            'current_status' => Monitor::STATUS_UNKNOWN,
            'last_checked_at' => null,
        ]);

        $this->assertSame('operational', $aggregator->evaluateService($upMonitor, false, 2000)['status']);
        $this->assertSame('degraded_performance', $aggregator->evaluateService($slowMonitor, false, 2000)['status']);
        $this->assertSame('major_outage', $aggregator->evaluateService($downMonitor, false, 2000)['status']);
        $this->assertSame('paused', $aggregator->evaluateService($pausedMonitor, false, 2000)['status']);
        $this->assertSame('no_data', $aggregator->evaluateService($uncheckedMonitor, false, 2000)['status']);
        $this->assertSame('maintenance', $aggregator->evaluateService($downMonitor, true, 2000)['status']);

        // Overall aggregation rules
        $this->assertSame('operational', $aggregator->aggregateOverall(['operational', 'paused'])['status']);
        $this->assertSame('degraded_performance', $aggregator->aggregateOverall(['operational', 'degraded_performance'])['status']);
        $this->assertSame('partial_outage', $aggregator->aggregateOverall(['operational', 'major_outage'])['status']);
        $this->assertSame('major_outage', $aggregator->aggregateOverall(['major_outage', 'major_outage'])['status']);
        $this->assertSame('maintenance', $aggregator->aggregateOverall(['operational'], true)['status']);
        $this->assertSame('no_data', $aggregator->aggregateOverall(['no_data', 'paused'])['status']);
        $this->assertSame('no_data', $aggregator->aggregateOverall([])['status']);
    }

    public function test_public_incident_updates_resolution_maintenance_lifecycle_and_cache_invalidation(): void
    {
        $page = StatusPage::factory()->published()->create(['slug' => 'acme-live']);
        $group = StatusPageGroup::query()->create([
            'status_page_id' => $page->id,
            'name' => 'Platform',
            'is_visible' => true,
        ]);
        $monitor = Monitor::factory()->create([
            'name' => 'Web App',
            'is_active' => true,
            'current_status' => Monitor::STATUS_UP,
            'last_checked_at' => now()->subMinute(),
            'last_response_time_ms' => 120,
        ]);
        $service = StatusPageService::query()->create([
            'status_page_id' => $page->id,
            'status_page_group_id' => $group->id,
            'monitor_id' => $monitor->id,
            'is_visible' => true,
        ]);

        // Prime public cache
        $this->getJson('/api/v1/public/status-pages/acme-live')
            ->assertOk()
            ->assertJsonPath('data.overall.status', 'operational');

        // Create a public incident via Admin API
        $incidentRes = $this->actingAs($this->admin)
            ->postJson('/api/v1/incidents', [
                'monitor_id' => $monitor->id,
                'public_title' => 'Checkout Degradation',
                'public_description' => 'Some payments are taking longer than usual.',
                'is_public' => true,
            ])
            ->assertCreated();

        $incidentId = (int) $incidentRes->json('data.id');

        // Post an update & resolve
        $this->actingAs($this->admin)
            ->postJson("/api/v1/incidents/{$incidentId}/updates", [
                'status' => 'identified',
                'message' => 'Root cause identified in payment queue.',
                'is_public' => true,
            ])
            ->assertCreated();

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/incidents/{$incidentId}/resolve", [
                'public_resolution_message' => 'Queue drained and payments restored.',
            ])
            ->assertOk();

        // Schedule an active in-progress maintenance window in America/New_York timezone
        $maintRes = $this->actingAs($this->admin)
            ->postJson("/api/v1/status-pages/{$page->id}/maintenance", [
                'title' => 'Cluster Upgrade',
                'description' => 'Upgrading primary nodes.',
                'scheduled_start_at' => now('America/New_York')->subMinutes(10)->format('Y-m-d\TH:i'),
                'scheduled_end_at' => now('America/New_York')->addMinutes(50)->format('Y-m-d\TH:i'),
                'timezone' => 'America/New_York',
                'is_public' => true,
                'service_ids' => [$service->id],
            ])
            ->assertCreated();

        $maintId = (int) $maintRes->json('data.id');

        // Cache was invalidated -> public page now shows Maintenance!
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/status-pages/acme-live')
            ->assertOk()
            ->assertJsonPath('data.overall.status', 'maintenance')
            ->assertJsonPath('data.active_maintenance.0.title', 'Cluster Upgrade');

        // Public incidents endpoint shows resolved incident, updates & resolution message
        $this->getJson('/api/v1/public/status-pages/acme-live/incidents')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Checkout Degradation')
            ->assertJsonPath('data.0.resolution_message', 'Queue drained and payments restored.')
            ->assertJsonPath('data.0.status', 'resolved');

        // Complete maintenance -> returns to operational
        $this->actingAs($this->admin)
            ->patchJson("/api/v1/status-pages/{$page->id}/maintenance/{$maintId}/complete")
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/status-pages/acme-live')
            ->assertOk()
            ->assertJsonPath('data.overall.status', 'operational');

        $this->getJson('/api/v1/public/status-pages/acme-live/maintenance')
            ->assertOk()
            ->assertJsonPath('data.completed.0.title', 'Cluster Upgrade');
    }

    public function test_public_history_computes_check_based_uptime_and_never_fabricates_empty_data(): void
    {
        $page = StatusPage::factory()->published()->create(['slug' => 'history-test']);
        $group = StatusPageGroup::query()->create([
            'status_page_id' => $page->id,
            'name' => 'API',
            'is_visible' => true,
        ]);
        $checkedMonitor = Monitor::factory()->create([
            'name' => 'Checked API',
            'is_active' => true,
            'current_status' => Monitor::STATUS_UP,
            'last_checked_at' => now(),
        ]);
        $emptyMonitor = Monitor::factory()->create([
            'name' => 'No Data API',
            'is_active' => true,
            'current_status' => Monitor::STATUS_UNKNOWN,
            'last_checked_at' => null,
        ]);

        StatusPageService::query()->create([
            'status_page_id' => $page->id,
            'status_page_group_id' => $group->id,
            'monitor_id' => $checkedMonitor->id,
            'is_visible' => true,
        ]);
        StatusPageService::query()->create([
            'status_page_id' => $page->id,
            'status_page_group_id' => $group->id,
            'monitor_id' => $emptyMonitor->id,
            'is_visible' => true,
        ]);

        // Empty history first -> null uptime, NEVER 100%
        $this->getJson('/api/v1/public/status-pages/history-test/history?days=7')
            ->assertOk()
            ->assertJsonPath('data.days', 7)
            ->assertJsonPath('data.overall_uptime_percent', null)
            ->assertJsonPath('data.total_checks', 0);

        // Add 3 UP + 1 DOWN checks today => 75%
        MonitorCheck::factory()->count(3)->create([
            'monitor_id' => $checkedMonitor->id,
            'status' => MonitorCheck::STATUS_UP,
            'checked_at' => now()->subMinutes(10),
        ]);
        MonitorCheck::factory()->create([
            'monitor_id' => $checkedMonitor->id,
            'status' => MonitorCheck::STATUS_DOWN,
            'checked_at' => now()->subMinutes(5),
        ]);

        $history = $this->getJson('/api/v1/public/status-pages/history-test/history?days=30')
            ->assertOk()
            ->json('data');

        $this->assertSame(30, $history['days']);
        $this->assertCount(30, $history['daily']);
        $this->assertEquals(75.0, $history['overall_uptime_percent']);
        $this->assertEquals(75.0, $history['services'][0]['uptime_percent']);
        $this->assertNull($history['services'][1]['uptime_percent']);
    }

    public function test_logo_upload_rejects_svg_and_serves_valid_png_only_when_published(): void
    {
        Storage::fake('public');

        $page = StatusPage::factory()->create([
            'slug' => 'logo-page',
            'is_published' => false,
            'is_public' => true,
        ]);

        // Reject SVG upload (XSS vector)
        $svg = UploadedFile::fake()->createWithContent('evil.svg', '<svg><script>alert(1)</script></svg>');
        $this->actingAs($this->admin)
            ->post("/api/v1/status-pages/{$page->id}/logo", ['logo' => $svg], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['logo']);

        // Reject tiny 10x10 PNG (below min 32x32)
        $tiny = UploadedFile::fake()->image('tiny.png', 10, 10);
        $this->actingAs($this->admin)
            ->post("/api/v1/status-pages/{$page->id}/logo", ['logo' => $tiny], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['logo']);

        // Accept valid 128x128 PNG
        $validPng = UploadedFile::fake()->image('brand.png', 128, 128);
        $this->actingAs($this->admin)
            ->post("/api/v1/status-pages/{$page->id}/logo", ['logo' => $validPng], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.has_logo', true);

        // Unpublished logo returns 404 publicly
        $this->get('/api/v1/public/status-pages/logo-page/logo')->assertNotFound();

        // Published logo returns image/png with nosniff
        $page->update(['is_published' => true]);
        $logoRes = $this->get('/api/v1/public/status-pages/logo-page/logo')->assertOk();
        $this->assertSame('image/png', $logoRes->headers->get('Content-Type'));
        $this->assertSame('nosniff', $logoRes->headers->get('X-Content-Type-Options'));

        // Delete logo
        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/status-pages/{$page->id}/logo")
            ->assertOk()
            ->assertJsonPath('data.has_logo', false);
    }

    public function test_public_endpoints_enforce_rate_limiting(): void
    {
        Config::set('status_pages.public_rate_limit_per_minute', 10);
        StatusPage::factory()->published()->create(['slug' => 'rate-limited']);

        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/v1/public/status-pages/rate-limited')->assertOk();
        }

        $this->getJson('/api/v1/public/status-pages/rate-limited')
            ->assertStatus(429)
            ->assertJsonPath('message', 'Too many status requests. Please slow down and try again shortly.');
    }
}
