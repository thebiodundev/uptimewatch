<?php

namespace Tests\Feature\AdvancedMonitoring;

use App\Jobs\CheckContentMonitorJob;
use App\Jobs\CheckDnsMonitorJob;
use App\Jobs\CheckDomainMonitorJob;
use App\Jobs\CheckSslMonitorJob;
use App\Models\AdvancedMonitoringIncident;
use App\Models\ContentMonitor;
use App\Models\DnsMonitor;
use App\Models\DomainMonitor;
use App\Models\MaintenanceWindow;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use App\Models\SslMonitor;
use App\Models\StatusPage;
use App\Models\User;
use App\Services\AdvancedMonitoring\ContentFetchResult;
use App\Services\AdvancedMonitoring\ContentMonitoringService;
use App\Services\AdvancedMonitoring\DnsLookupInterface;
use App\Services\AdvancedMonitoring\DnsMonitoringService;
use App\Services\AdvancedMonitoring\DomainMonitoringService;
use App\Services\AdvancedMonitoring\PerformanceIntelligenceService;
use App\Services\AdvancedMonitoring\RdapClientInterface;
use App\Services\AdvancedMonitoring\RdapLookupResult;
use App\Services\AdvancedMonitoring\SafeContentFetcherInterface;
use App\Services\AdvancedMonitoring\SslInspectionResult;
use App\Services\AdvancedMonitoring\SslInspectorInterface;
use App\Services\AdvancedMonitoring\SslMonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdvancedMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
        ]);

        NotificationSetting::current()->update([
            'email_enabled' => true,
            'email_recipient' => 'ops@example.com',
            'telegram_enabled' => true,
            'telegram_chat_id' => '123456789',
            'adv_notify_ssl_expiry' => true,
            'adv_notify_ssl_errors' => true,
            'adv_notify_domain_expiry' => true,
            'adv_notify_dns_changes' => true,
            'adv_notify_slow_response' => true,
            'adv_notify_content_failures' => true,
        ]);

        config(['services.telegram.bot_token' => 'test-bot-token']);
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/advanced-monitoring/overview')->assertUnauthorized();
        $this->getJson('/api/v1/advanced-monitoring/ssl')->assertUnauthorized();
        $this->getJson('/api/v1/advanced-monitoring/domains')->assertUnauthorized();
        $this->getJson('/api/v1/advanced-monitoring/dns')->assertUnauthorized();
        $this->getJson('/api/v1/advanced-monitoring/performance')->assertUnauthorized();
        $this->getJson('/api/v1/advanced-monitoring/content')->assertUnauthorized();
    }

    public function test_ssl_valid_expiring_expired_invalid_deduplication_and_recovery(): void
    {
        Queue::fake();
        Carbon::setTestNow(Carbon::parse('2026-06-01 12:00:00', 'UTC'));

        $mockResult = new SslInspectionResult(
            valid: true,
            status: SslMonitor::STATUS_VALID,
            issuer: "Let's Encrypt R10",
            subject: 'example.com',
            sanList: ['example.com', 'www.example.com'],
            validFrom: now()->utc()->subDays(10)->toImmutable(),
            expiresAt: now()->utc()->addDays(60)->toImmutable(),
        );

        $this->app->bind(SslInspectorInterface::class, static function () use (&$mockResult): SslInspectorInterface {
            return new class($mockResult) implements SslInspectorInterface
            {
                public function __construct(private SslInspectionResult &$result) {}

                public function inspect(string $hostname, int $port = 443, int $timeoutSeconds = 10): SslInspectionResult
                {
                    return $this->result;
                }
            };
        });

        // SSRF / localhost hostname rejected on creation
        $this->actingAs($this->admin)->postJson('/api/v1/advanced-monitoring/ssl', [
            'name' => 'Local SSL',
            'hostname' => 'localhost',
        ])->assertUnprocessable();

        $createRes = $this->actingAs($this->admin)->postJson('/api/v1/advanced-monitoring/ssl', [
            'name' => 'Example HTTPS',
            'hostname' => 'example.com',
            'alert_thresholds' => [30, 14, 7, 3, 1],
            'run_initial_check' => true,
        ])->assertCreated();

        $sslId = $createRes->json('data.id');
        $this->assertSame(SslMonitor::STATUS_VALID, $createRes->json('data.current_status'));
        $this->assertSame(60, $createRes->json('data.days_remaining'));
        $this->assertSame(0, NotificationLog::query()->count());

        // Move to expiring soon (10 days -> crosses 14d threshold)
        $mockResult = new SslInspectionResult(
            valid: true,
            status: SslMonitor::STATUS_VALID,
            issuer: "Let's Encrypt R10",
            subject: 'example.com',
            sanList: ['example.com'],
            validFrom: now()->utc()->subDays(80)->toImmutable(),
            expiresAt: now()->utc()->addDays(10)->toImmutable(),
        );

        $this->actingAs($this->admin)->postJson("/api/v1/advanced-monitoring/ssl/{$sslId}/check-now")
            ->assertOk()
            ->assertJsonPath('data.current_status', SslMonitor::STATUS_EXPIRING_SOON);

        // 1 email + 1 telegram dispatched for threshold 14
        $this->assertSame(2, NotificationLog::query()->where('event_type', NotificationLog::EVENT_ADVANCED_ALERT)->count());

        // Re-running check at same threshold must NOT send duplicate notifications
        $this->actingAs($this->admin)->postJson("/api/v1/advanced-monitoring/ssl/{$sslId}/check-now")->assertOk();
        $this->assertSame(2, NotificationLog::query()->where('event_type', NotificationLog::EVENT_ADVANCED_ALERT)->count());

        // Renewed certificate -> recovers & resolves open incident
        $mockResult = new SslInspectionResult(
            valid: true,
            status: SslMonitor::STATUS_VALID,
            issuer: "Let's Encrypt R10",
            subject: 'example.com',
            sanList: ['example.com'],
            validFrom: now()->utc()->toImmutable(),
            expiresAt: now()->utc()->addDays(89)->toImmutable(),
        );

        $this->actingAs($this->admin)->postJson("/api/v1/advanced-monitoring/ssl/{$sslId}/check-now")
            ->assertOk()
            ->assertJsonPath('data.current_status', SslMonitor::STATUS_VALID);

        $this->assertSame(0, AdvancedMonitoringIncident::query()->where('status', AdvancedMonitoringIncident::STATUS_OPEN)->count());
        $this->assertSame(4, NotificationLog::query()->where('event_type', NotificationLog::EVENT_ADVANCED_ALERT)->count());

        // Expired certificate
        $mockResult = new SslInspectionResult(
            valid: true,
            status: SslMonitor::STATUS_VALID,
            issuer: "Let's Encrypt R10",
            subject: 'example.com',
            sanList: ['example.com'],
            validFrom: now()->utc()->subDays(95)->toImmutable(),
            expiresAt: now()->utc()->subDays(2)->toImmutable(),
        );
        $this->actingAs($this->admin)->postJson("/api/v1/advanced-monitoring/ssl/{$sslId}/check-now")
            ->assertOk()
            ->assertJsonPath('data.current_status', SslMonitor::STATUS_EXPIRED);

        // Invalid / hostname mismatch
        $mockResult = new SslInspectionResult(
            valid: false,
            status: SslMonitor::STATUS_INVALID,
            errorMessage: 'Certificate hostname mismatch.',
        );
        $this->actingAs($this->admin)->postJson("/api/v1/advanced-monitoring/ssl/{$sslId}/check-now")
            ->assertOk()
            ->assertJsonPath('data.current_status', SslMonitor::STATUS_INVALID);

        // History endpoint returns real records
        $this->actingAs($this->admin)->getJson("/api/v1/advanced-monitoring/ssl/{$sslId}/history")
            ->assertOk()
            ->assertJsonCount(6, 'data');

        Carbon::setTestNow();
    }

    public function test_domain_rdap_valid_unknown_manual_override_and_expired(): void
    {
        Queue::fake();
        Carbon::setTestNow(Carbon::parse('2026-06-01 12:00:00', 'UTC'));

        $rdapResult = new RdapLookupResult(
            succeeded: true,
            registrar: 'Cloudflare Registrar',
            statuses: ['client transfer prohibited'],
            expiresAt: now()->utc()->addDays(120)->toImmutable(),
        );

        $this->app->bind(RdapClientInterface::class, static function () use (&$rdapResult): RdapClientInterface {
            return new class($rdapResult) implements RdapClientInterface
            {
                public function __construct(private RdapLookupResult &$result) {}

                public function lookup(string $domain, bool $bypassCache = false): RdapLookupResult
                {
                    return $this->result;
                }
            };
        });

        // 1. Valid RDAP expiry
        $res = $this->actingAs($this->admin)->postJson('/api/v1/advanced-monitoring/domains', [
            'name' => 'Primary Domain',
            'domain' => 'example.com',
            'run_initial_check' => true,
        ])->assertCreated();

        $this->assertSame(DomainMonitor::STATUS_ACTIVE, $res->json('data.current_status'));
        $this->assertSame('rdap', $res->json('data.expiry_source'));
        $this->assertSame('Cloudflare Registrar', $res->json('data.registrar'));

        // 2. RDAP returns no expiry -> explicitly marked unknown (never fabricated as active!)
        $rdapResult = new RdapLookupResult(
            succeeded: true,
            registrar: 'Registry Privacy',
            statuses: ['active'],
            expiresAt: null,
        );

        $unknownRes = $this->actingAs($this->admin)->postJson('/api/v1/advanced-monitoring/domains', [
            'name' => 'No-RDAP Domain',
            'domain' => 'example.ng',
            'run_initial_check' => true,
        ])->assertCreated();

        $unknownId = $unknownRes->json('data.id');
        $this->assertSame(DomainMonitor::STATUS_UNKNOWN, $unknownRes->json('data.current_status'));
        $this->assertNull($unknownRes->json('data.effective_expires_at'));
        $this->assertSame('unknown', $unknownRes->json('data.expiry_source'));

        // 3. Administrator sets manual expiry date (5 days away -> expiring_soon)
        $this->actingAs($this->admin)->putJson("/api/v1/advanced-monitoring/domains/{$unknownId}", [
            'name' => 'No-RDAP Domain',
            'domain' => 'example.ng',
            'manual_expires_at' => now()->utc()->addDays(5)->toISOString(),
        ])
            ->assertOk()
            ->assertJsonPath('data.current_status', DomainMonitor::STATUS_EXPIRING_SOON)
            ->assertJsonPath('data.expiry_source', 'manual');

        // 4. Refresh triggers expiry alert; expired manual date marks expired
        $this->actingAs($this->admin)->postJson("/api/v1/advanced-monitoring/domains/{$unknownId}/refresh")
            ->assertOk()
            ->assertJsonPath('data.current_status', DomainMonitor::STATUS_EXPIRING_SOON);

        $this->actingAs($this->admin)->putJson("/api/v1/advanced-monitoring/domains/{$unknownId}", [
            'name' => 'No-RDAP Domain',
            'domain' => 'example.ng',
            'manual_expires_at' => now()->utc()->subDays(1)->toISOString(),
        ])
            ->assertOk()
            ->assertJsonPath('data.current_status', DomainMonitor::STATUS_EXPIRED);

        Carbon::setTestNow();
    }

    public function test_dns_monitoring_normalization_change_missing_and_acknowledgement(): void
    {
        Queue::fake();

        // Normalization ensures ordering, trailing dots, and casing never cause false positives
        $normA = DnsMonitoringService::normalizeRecords(['203.0.113.20', '203.0.113.10'], 'A');
        $normB = DnsMonitoringService::normalizeRecords(['203.0.113.10', '203.0.113.20'], 'A');
        $this->assertSame($normA, $normB);

        $normMx = DnsMonitoringService::normalizeRecords(['10  MAIL.EXAMPLE.COM.'], 'MX');
        $this->assertSame(['10 mail.example.com'], $normMx);

        $normTxt = DnsMonitoringService::normalizeRecords(['"v=spf1 include:_spf.example.com ~all"'], 'TXT');
        $this->assertSame(['v=spf1 include:_spf.example.com ~all'], $normTxt);

        $dnsResponse = ['succeeded' => true, 'records' => ['93.184.216.34', '93.184.216.35'], 'error' => null];
        $this->app->bind(DnsLookupInterface::class, static function () use (&$dnsResponse): DnsLookupInterface {
            return new class($dnsResponse) implements DnsLookupInterface
            {
                public function __construct(private array &$response) {}

                public function query(string $domain, string $recordType): array
                {
                    return $this->response;
                }
            };
        });

        // Expected values in reverse order -> should still MATCH without false alert
        $res = $this->actingAs($this->admin)->postJson('/api/v1/advanced-monitoring/dns', [
            'name' => 'Primary A Records',
            'domain' => 'example.com',
            'record_type' => 'A',
            'expected_values' => ['93.184.216.35', '93.184.216.34'],
            'run_initial_check' => true,
        ])->assertCreated();

        $dnsId = $res->json('data.id');
        $this->assertSame(DnsMonitor::STATUS_MATCHED, $res->json('data.current_status'));
        $this->assertFalse($res->json('data.has_unacknowledged_change'));

        // Unexpected DNS change
        $dnsResponse = ['succeeded' => true, 'records' => ['93.184.216.99'], 'error' => null];
        $this->actingAs($this->admin)->postJson("/api/v1/advanced-monitoring/dns/{$dnsId}/check-now")
            ->assertOk()
            ->assertJsonPath('data.current_status', DnsMonitor::STATUS_CHANGED)
            ->assertJsonPath('data.has_unacknowledged_change', true);

        $this->assertSame(1, AdvancedMonitoringIncident::query()->where('category', 'dns')->where('status', 'open')->count());

        // Acknowledge expected change -> updates baseline & resolves open incident
        $this->actingAs($this->admin)->postJson("/api/v1/advanced-monitoring/dns/{$dnsId}/acknowledge")
            ->assertOk()
            ->assertJsonPath('data.current_status', DnsMonitor::STATUS_MATCHED)
            ->assertJsonPath('data.has_unacknowledged_change', false)
            ->assertJsonPath('data.expected_values.0', '93.184.216.99');

        $this->assertSame(0, AdvancedMonitoringIncident::query()->where('category', 'dns')->where('status', 'open')->count());

        // Missing DNS records
        $dnsResponse = ['succeeded' => true, 'records' => [], 'error' => null];
        $this->actingAs($this->admin)->postJson("/api/v1/advanced-monitoring/dns/{$dnsId}/check-now")
            ->assertOk()
            ->assertJsonPath('data.current_status', DnsMonitor::STATUS_MISSING);
    }

    public function test_response_time_intelligence_percentiles_sustained_degradation_and_recovery(): void
    {
        Queue::fake();
        Carbon::setTestNow(Carbon::parse('2026-06-01 12:00:00', 'UTC'));

        $monitor = Monitor::factory()->create([
            'name' => 'API Gateway',
            'url' => 'https://api.example.com',
            'is_active' => true,
            'current_status' => Monitor::STATUS_UP,
            'latency_threshold_ms' => 1000,
            'latency_consecutive_threshold' => 3,
        ]);

        // Previous period checks (~200ms)
        foreach ([180, 200, 220] as $i => $ms) {
            MonitorCheck::query()->create([
                'monitor_id' => $monitor->id,
                'status' => MonitorCheck::STATUS_UP,
                'http_status_code' => 200,
                'response_time_ms' => $ms,
                'checked_at' => now()->utc()->subHours(30)->addMinutes($i * 10),
            ]);
        }

        $perfService = app(PerformanceIntelligenceService::class);

        // Current period checks: 2 fast + 3 consecutive slow -> triggers sustained degradation on 3rd slow check
        foreach ([210, 240, 1200, 1350, 1500] as $i => $ms) {
            $check = MonitorCheck::query()->create([
                'monitor_id' => $monitor->id,
                'status' => MonitorCheck::STATUS_UP,
                'http_status_code' => 200,
                'response_time_ms' => $ms,
                'checked_at' => now()->utc()->subMinutes(50 - ($i * 10)),
            ]);
            $monitor->update(['last_response_time_ms' => $ms]);
            $perfService->evaluateCheckLatency($monitor->fresh(), $check);
        }

        $monitor->refresh();
        $this->assertTrue($monitor->is_performance_degraded);
        $this->assertSame(3, $monitor->consecutive_slow_checks);
        $this->assertSame(1, AdvancedMonitoringIncident::query()->where('category', 'performance')->where('status', 'open')->count());

        // Performance API reports real P50/P95/P99, previous comparison, slow & spike flags
        $res = $this->actingAs($this->admin)->getJson('/api/v1/advanced-monitoring/performance?range=24h')
            ->assertOk();

        $this->assertSame(5, $res->json('data.summary.samples'));
        $this->assertSame(1200, $res->json('data.summary.p50_ms'));
        $this->assertSame(1500, $res->json('data.summary.p95_ms'));
        $this->assertSame(1500, $res->json('data.summary.p99_ms'));
        $this->assertSame(200, (int) $res->json('data.summary.previous_avg_ms'));
        $this->assertSame(1, $res->json('data.summary.slow_monitors_count'));
        $this->assertTrue($res->json('data.monitors.0.has_spike'));

        // Fast check restores performance and resolves incident
        $fastCheck = MonitorCheck::query()->create([
            'monitor_id' => $monitor->id,
            'status' => MonitorCheck::STATUS_UP,
            'http_status_code' => 200,
            'response_time_ms' => 190,
            'checked_at' => now()->utc(),
        ]);
        $perfService->evaluateCheckLatency($monitor->fresh(), $fastCheck);

        $monitor->refresh();
        $this->assertFalse($monitor->is_performance_degraded);
        $this->assertSame(0, AdvancedMonitoringIncident::query()->where('category', 'performance')->where('status', 'open')->count());

        // Update threshold via API
        $this->actingAs($this->admin)->putJson("/api/v1/advanced-monitoring/performance/monitors/{$monitor->id}/thresholds", [
            'latency_threshold_ms' => 1500,
            'latency_consecutive_threshold' => 4,
        ])->assertOk()->assertJsonPath('data.latency_threshold_ms', 1500);

        Carbon::setTestNow();
    }

    public function test_content_monitoring_rules_security_and_change_detection(): void
    {
        Queue::fake();

        $fetchResult = new ContentFetchResult(
            succeeded: true,
            httpStatusCode: 200,
            responseTimeMs: 145,
            contentType: 'text/html',
            bytesRead: 512,
            body: '<html><head><title>Acme Status Portal</title></head><body><h1>All systems online</h1><script>alert(1)</script></body></html>',
        );

        $this->app->bind(SafeContentFetcherInterface::class, static function () use (&$fetchResult): SafeContentFetcherInterface {
            return new class($fetchResult) implements SafeContentFetcherInterface
            {
                public function __construct(private ContentFetchResult &$result) {}

                public function fetch(string $url, int $timeoutSeconds, int $maxBytes): ContentFetchResult
                {
                    return $this->result;
                }
            };
        });

        // SSRF URL rejected
        $this->actingAs($this->admin)->postJson('/api/v1/advanced-monitoring/content', [
            'name' => 'Internal SSRF',
            'url' => 'http://169.254.169.254/latest/meta-data/',
            'rule_type' => ContentMonitor::RULE_KEYWORD_PRESENT,
            'expected_value' => 'ami-id',
        ])->assertUnprocessable();

        // 1. keyword_present pass -> fail
        $kwRes = $this->actingAs($this->admin)->postJson('/api/v1/advanced-monitoring/content', [
            'name' => 'Homepage Keyword',
            'url' => 'https://example.com',
            'rule_type' => ContentMonitor::RULE_KEYWORD_PRESENT,
            'expected_value' => 'All systems online',
            'run_initial_check' => true,
        ])->assertCreated();

        $kwId = $kwRes->json('data.id');
        $this->assertSame(ContentMonitor::STATUS_MATCHED, $kwRes->json('data.current_status'));
        $this->assertSame('Acme Status Portal', $kwRes->json('data.last_page_title'));

        // Missing keyword fails & opens incident
        $fetchResult = new ContentFetchResult(
            succeeded: true,
            httpStatusCode: 200,
            responseTimeMs: 150,
            contentType: 'text/html',
            bytesRead: 120,
            body: '<html><head><title>Error</title></head><body>Maintenance error</body></html>',
        );
        $this->actingAs($this->admin)->postJson("/api/v1/advanced-monitoring/content/{$kwId}/check-now")
            ->assertOk()
            ->assertJsonPath('data.current_status', ContentMonitor::STATUS_FAILED);

        // 2. keyword_absent rejects prohibited word
        $absentRes = $this->actingAs($this->admin)->postJson('/api/v1/advanced-monitoring/content', [
            'name' => 'No Maintenance Banner',
            'url' => 'https://example.com',
            'rule_type' => ContentMonitor::RULE_KEYWORD_ABSENT,
            'expected_value' => 'Maintenance error',
            'run_initial_check' => true,
        ])->assertCreated();
        $this->assertSame(ContentMonitor::STATUS_FAILED, $absentRes->json('data.current_status'));

        // 3. page_title check
        $titleRes = $this->actingAs($this->admin)->postJson('/api/v1/advanced-monitoring/content', [
            'name' => 'Title Check',
            'url' => 'https://example.com',
            'rule_type' => ContentMonitor::RULE_PAGE_TITLE,
            'expected_value' => 'Error',
            'run_initial_check' => true,
        ])->assertCreated();
        $this->assertSame(ContentMonitor::STATUS_MATCHED, $titleRes->json('data.current_status'));

        // 4. content_change detects SHA-256 fingerprint drift
        $changeRes = $this->actingAs($this->admin)->postJson('/api/v1/advanced-monitoring/content', [
            'name' => 'Change Detector',
            'url' => 'https://example.com',
            'rule_type' => ContentMonitor::RULE_CONTENT_CHANGE,
            'run_initial_check' => true,
        ])->assertCreated();
        $changeId = $changeRes->json('data.id');
        $this->assertSame(ContentMonitor::STATUS_MATCHED, $changeRes->json('data.current_status'));

        $fetchResult = new ContentFetchResult(
            succeeded: true,
            httpStatusCode: 200,
            responseTimeMs: 110,
            contentType: 'text/html',
            bytesRead: 90,
            body: '<html><body>Totally altered homepage text</body></html>',
        );
        $this->actingAs($this->admin)->postJson("/api/v1/advanced-monitoring/content/{$changeId}/check-now")
            ->assertOk()
            ->assertJsonPath('data.current_status', ContentMonitor::STATUS_CHANGED);

        // 5. Unsafe Content-Type (binary/executable) is rejected safely
        $fetchResult = new ContentFetchResult(
            succeeded: true,
            httpStatusCode: 200,
            responseTimeMs: 90,
            contentType: 'application/octet-stream',
            bytesRead: 64,
            body: 'binary',
        );
        $this->actingAs($this->admin)->postJson("/api/v1/advanced-monitoring/content/{$kwId}/check-now")
            ->assertOk()
            ->assertJsonPath('data.current_status', ContentMonitor::STATUS_ERROR);
    }

    public function test_maintenance_window_suppresses_alerts_preserves_history_and_resumes_after(): void
    {
        Queue::fake();
        Carbon::setTestNow(Carbon::parse('2026-06-01 12:00:00', 'UTC'));

        $page = StatusPage::query()->create([
            'name' => 'Ops Status',
            'slug' => 'ops-status',
            'is_published' => true,
            'is_public' => true,
        ]);

        // Active global maintenance window
        $window = MaintenanceWindow::query()->create([
            'status_page_id' => $page->id,
            'title' => 'Planned TLS Rotation',
            'status' => MaintenanceWindow::STATUS_IN_PROGRESS,
            'timezone' => 'UTC',
            'scheduled_start_at' => now()->utc()->subMinutes(15),
            'scheduled_end_at' => now()->utc()->addMinutes(45),
            'is_public' => true,
        ]);

        $this->app->bind(SslInspectorInterface::class, static function (): SslInspectorInterface {
            return new class implements SslInspectorInterface
            {
                public function inspect(string $hostname, int $port = 443, int $timeoutSeconds = 10): SslInspectionResult
                {
                    return new SslInspectionResult(
                        valid: true,
                        status: SslMonitor::STATUS_VALID,
                        issuer: "Let's Encrypt",
                        subject: $hostname,
                        sanList: [$hostname],
                        validFrom: now()->utc()->subDays(85)->toImmutable(),
                        expiresAt: now()->utc()->addDays(5)->toImmutable(),
                    );
                }
            };
        });

        $ssl = SslMonitor::query()->create([
            'name' => 'TLS Cert',
            'hostname' => 'example.com',
            'alert_thresholds' => [30, 14, 7, 3, 1],
        ]);

        // Check during maintenance: real history IS recorded, incident recorded as suppressed, 0 alerts dispatched
        app(SslMonitoringService::class)->check($ssl);

        $this->assertSame(1, $ssl->histories()->count());
        $this->assertSame(SslMonitor::STATUS_EXPIRING_SOON, $ssl->fresh()->current_status);
        $this->assertSame(0, NotificationLog::query()->count());
        $this->assertTrue(AdvancedMonitoringIncident::query()->firstOrFail()->suppressed_by_maintenance);

        // End maintenance -> next check resumes alerts normally
        $window->update([
            'status' => MaintenanceWindow::STATUS_COMPLETED,
            'scheduled_end_at' => now()->utc()->subMinute(),
        ]);

        app(SslMonitoringService::class)->check($ssl->fresh());
        $this->assertSame(2, $ssl->histories()->count());
        $this->assertSame(2, NotificationLog::query()->where('event_type', NotificationLog::EVENT_ADVANCED_ALERT)->count());

        Carbon::setTestNow();
    }

    public function test_public_status_page_privacy_and_dashboard_reports_scheduler_integration(): void
    {
        Queue::fake();

        $page = StatusPage::query()->create([
            'name' => 'Public Platform',
            'slug' => 'public-platform',
            'is_published' => true,
            'is_public' => true,
        ]);

        // Private TXT record (must NEVER appear publicly)
        DnsMonitor::query()->create([
            'name' => 'Internal Secret TXT',
            'domain' => 'secret.example.com',
            'record_type' => 'TXT',
            'expected_values' => ['super-secret-verification-token-12345'],
            'actual_values' => ['super-secret-verification-token-12345'],
            'current_status' => DnsMonitor::STATUS_MATCHED,
            'is_public_exposed' => false,
        ]);

        // Publicly opted-in TXT monitor: status label is visible, TXT value is NEVER exposed!
        DnsMonitor::query()->create([
            'name' => 'Public SPF Health',
            'domain' => 'example.com',
            'record_type' => 'TXT',
            'expected_values' => ['hidden-txt-payload-do-not-leak'],
            'actual_values' => ['hidden-txt-payload-do-not-leak'],
            'current_status' => DnsMonitor::STATUS_MATCHED,
            'is_public_exposed' => true,
        ]);

        // Publicly opted-in SSL monitor
        SslMonitor::query()->create([
            'name' => 'Edge TLS',
            'hostname' => 'internal-origin.example.com',
            'current_status' => SslMonitor::STATUS_EXPIRING_SOON,
            'issuer' => 'Private Internal CA',
            'is_public_exposed' => true,
        ]);

        $publicRes = $this->getJson("/api/v1/public/status-pages/{$page->slug}")->assertOk();
        $rawJson = $publicRes->getContent();

        $this->assertStringNotContainsString('super-secret-verification-token-12345', $rawJson);
        $this->assertStringNotContainsString('hidden-txt-payload-do-not-leak', $rawJson);
        $this->assertStringNotContainsString('Private Internal CA', $rawJson);
        $this->assertStringNotContainsString('internal-origin.example.com', $rawJson);
        $publicRes->assertJsonCount(2, 'data.advanced_services');

        // Dashboard Overview includes real advancedMonitoring counts
        $this->actingAs($this->admin)->getJson('/api/v1/dashboard/overview?range=24h')
            ->assertOk()
            ->assertJsonPath('advancedMonitoring.sslExpiringSoon', 1);

        // Reports Overview + PDF export include real advanced_monitoring summary
        $this->actingAs($this->admin)->getJson('/api/v1/reports/overview?preset=7d')
            ->assertOk()
            ->assertJsonPath('data.advanced_monitoring.ssl.expiring_soon', 1);

        $this->actingAs($this->admin)->get('/api/v1/reports/export/pdf?preset=7d')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Scheduler command dispatches due advanced monitoring jobs
        DomainMonitor::query()->create(['name' => 'Due Domain', 'domain' => 'example.com', 'next_check_at' => now()->subMinute()]);
        ContentMonitor::query()->create([
            'name' => 'Due Content',
            'url' => 'https://example.com',
            'rule_type' => ContentMonitor::RULE_KEYWORD_PRESENT,
            'expected_value' => 'OK',
            'next_check_at' => now()->subMinute(),
        ]);

        $exitCode = Artisan::call('uptimewatch:dispatch-advanced-checks');
        $this->assertSame(0, $exitCode);

        Queue::assertPushed(CheckSslMonitorJob::class);
        Queue::assertPushed(CheckDomainMonitorJob::class);
        Queue::assertPushed(CheckDnsMonitorJob::class);
        Queue::assertPushed(CheckContentMonitorJob::class);

        // Alert policy toggles persist cleanly
        $this->actingAs($this->admin)->putJson('/api/v1/advanced-monitoring/alert-policies', [
            'adv_notify_ssl_expiry' => true,
            'adv_notify_ssl_errors' => false,
            'adv_notify_domain_expiry' => true,
            'adv_notify_dns_changes' => true,
            'adv_notify_slow_response' => false,
            'adv_notify_content_failures' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.adv_notify_ssl_errors', false)
            ->assertJsonPath('data.adv_notify_slow_response', false);
    }
}
