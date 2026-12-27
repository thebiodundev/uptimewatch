<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AdvancedMonitoringIncident;
use App\Models\ContentMonitor;
use App\Models\DnsMonitor;
use App\Models\DomainMonitor;
use App\Models\Monitor;
use App\Models\NotificationSetting;
use App\Models\SslMonitor;
use App\Services\AdvancedMonitoring\ContentMonitoringService;
use App\Services\AdvancedMonitoring\DnsMonitoringService;
use App\Services\AdvancedMonitoring\DomainMonitoringService;
use App\Services\AdvancedMonitoring\PerformanceIntelligenceService;
use App\Services\AdvancedMonitoring\SslMonitoringService;
use App\Services\Monitoring\MonitorUrlValidator;
use App\Services\Reports\ReportCacheVersion;
use App\Services\StatusPages\StatusPageCacheVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdvancedMonitoringController extends Controller
{
    public function __construct(
        private readonly MonitorUrlValidator $urlValidator,
        private readonly SslMonitoringService $sslService,
        private readonly DomainMonitoringService $domainService,
        private readonly DnsMonitoringService $dnsService,
        private readonly ContentMonitoringService $contentService,
        private readonly PerformanceIntelligenceService $performanceService,
    ) {}

    public function overview(): JsonResponse
    {
        $sslAll = SslMonitor::query()->get();
        $domainAll = DomainMonitor::query()->get();
        $dnsAll = DnsMonitor::query()->get();
        $contentAll = ContentMonitor::query()->get();

        $slowWebsites = Monitor::query()
            ->where('is_active', true)
            ->where('is_performance_degraded', true)
            ->count();

        $recentIncidents = AdvancedMonitoringIncident::query()
            ->latest('started_at')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(static fn (AdvancedMonitoringIncident $inc): array => [
                'id' => $inc->id,
                'category' => $inc->category,
                'subject_type' => $inc->subject_type,
                'subject_id' => $inc->subject_id,
                'subject_name' => $inc->subject_name,
                'severity' => $inc->severity,
                'title' => $inc->title,
                'description' => $inc->description,
                'status' => $inc->status,
                'suppressed_by_maintenance' => (bool) $inc->suppressed_by_maintenance,
                'started_at' => $inc->started_at?->toISOString(),
                'resolved_at' => $inc->resolved_at?->toISOString(),
            ])
            ->values()
            ->all();

        $setting = NotificationSetting::current();

        return response()->json([
            'summary' => [
                'ssl_total' => $sslAll->count(),
                'ssl_valid' => $sslAll->where('current_status', SslMonitor::STATUS_VALID)->count(),
                'ssl_expiring_soon' => $sslAll->where('current_status', SslMonitor::STATUS_EXPIRING_SOON)->count(),
                'ssl_expired' => $sslAll->where('current_status', SslMonitor::STATUS_EXPIRED)->count(),
                'ssl_errors' => $sslAll->whereIn('current_status', [SslMonitor::STATUS_INVALID, SslMonitor::STATUS_ERROR])->count(),
                'domain_total' => $domainAll->count(),
                'domain_active' => $domainAll->where('current_status', DomainMonitor::STATUS_ACTIVE)->count(),
                'domain_expiring_soon' => $domainAll->where('current_status', DomainMonitor::STATUS_EXPIRING_SOON)->count(),
                'domain_expired' => $domainAll->where('current_status', DomainMonitor::STATUS_EXPIRED)->count(),
                'domain_unknown' => $domainAll->whereIn('current_status', [DomainMonitor::STATUS_UNKNOWN, DomainMonitor::STATUS_ERROR])->count(),
                'dns_total' => $dnsAll->count(),
                'dns_matched' => $dnsAll->where('current_status', DnsMonitor::STATUS_MATCHED)->count(),
                'dns_changes_detected' => $dnsAll->whereIn('current_status', [DnsMonitor::STATUS_CHANGED, DnsMonitor::STATUS_MISSING, DnsMonitor::STATUS_ERROR])->count(),
                'slow_websites' => $slowWebsites,
                'content_total' => $contentAll->count(),
                'content_matched' => $contentAll->where('current_status', ContentMonitor::STATUS_MATCHED)->count(),
                'content_failures' => $contentAll->whereIn('current_status', [ContentMonitor::STATUS_FAILED, ContentMonitor::STATUS_CHANGED, ContentMonitor::STATUS_ERROR])->count(),
                'open_incidents' => AdvancedMonitoringIncident::query()->where('status', AdvancedMonitoringIncident::STATUS_OPEN)->count(),
            ],
            'alert_policies' => $this->formatAlertPolicies($setting),
            'recent_incidents' => $recentIncidents,
        ]);
    }

    public function alertPolicies(): JsonResponse
    {
        return response()->json([
            'data' => $this->formatAlertPolicies(NotificationSetting::current()),
        ]);
    }

    public function updateAlertPolicies(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'adv_notify_ssl_expiry' => ['required', 'boolean'],
            'adv_notify_ssl_errors' => ['required', 'boolean'],
            'adv_notify_domain_expiry' => ['required', 'boolean'],
            'adv_notify_dns_changes' => ['required', 'boolean'],
            'adv_notify_slow_response' => ['required', 'boolean'],
            'adv_notify_content_failures' => ['required', 'boolean'],
        ]);

        $setting = NotificationSetting::current();
        $setting->update($validated);

        return response()->json([
            'message' => 'Advanced alert policies saved.',
            'data' => $this->formatAlertPolicies($setting->fresh()),
        ]);
    }

    // -------------------------------------------------------------------------
    // SSL Certificate Monitoring
    // -------------------------------------------------------------------------

    public function sslIndex(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');

        $query = SslMonitor::query()->latest('id');

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $query->where(static function ($q) use ($escaped): void {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('hostname', 'like', "%{$escaped}%")
                    ->orWhere('issuer', 'like', "%{$escaped}%");
            });
        }

        if (in_array($status, [
            SslMonitor::STATUS_PENDING,
            SslMonitor::STATUS_VALID,
            SslMonitor::STATUS_EXPIRING_SOON,
            SslMonitor::STATUS_EXPIRED,
            SslMonitor::STATUS_INVALID,
            SslMonitor::STATUS_ERROR,
        ], true)) {
            $query->where('current_status', $status);
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn (SslMonitor $m): array => $this->formatSsl($m))->values()->all(),
            'meta' => $this->paginationMeta($paginator),
        ]);
    }

    public function sslStore(Request $request): JsonResponse
    {
        $validated = $this->validateSslPayload($request);
        $hostname = $this->sanitizePublicHostname($validated['hostname']);
        if ($hostname === null) {
            return response()->json([
                'message' => 'Enter a valid public HTTPS hostname (private, loopback, or internal hostnames are not allowed).',
                'errors' => ['hostname' => ['Enter a valid public HTTPS hostname.']],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $monitor = SslMonitor::query()->create([
            'monitor_id' => $validated['monitor_id'] ?? null,
            'name' => trim($validated['name']),
            'hostname' => $hostname,
            'port' => (int) ($validated['port'] ?? 443),
            'check_interval_minutes' => (int) ($validated['check_interval_minutes'] ?? 360),
            'alert_thresholds' => $validated['alert_thresholds'] ?? SslMonitor::DEFAULT_THRESHOLDS,
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'is_public_exposed' => (bool) ($validated['is_public_exposed'] ?? false),
            'next_check_at' => now()->utc(),
        ]);

        if ($request->boolean('run_initial_check', false)) {
            $this->sslService->check($monitor);
            $monitor = $monitor->fresh();
        }

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'SSL monitor created successfully.',
            'data' => $this->formatSsl($monitor),
        ], Response::HTTP_CREATED);
    }

    public function sslUpdate(Request $request, SslMonitor $sslMonitor): JsonResponse
    {
        $validated = $this->validateSslPayload($request);
        $hostname = $this->sanitizePublicHostname($validated['hostname']);
        if ($hostname === null) {
            return response()->json([
                'message' => 'Enter a valid public HTTPS hostname.',
                'errors' => ['hostname' => ['Enter a valid public HTTPS hostname.']],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $sslMonitor->update([
            'monitor_id' => $validated['monitor_id'] ?? null,
            'name' => trim($validated['name']),
            'hostname' => $hostname,
            'port' => (int) ($validated['port'] ?? 443),
            'check_interval_minutes' => (int) ($validated['check_interval_minutes'] ?? $sslMonitor->check_interval_minutes),
            'alert_thresholds' => $validated['alert_thresholds'] ?? $sslMonitor->alert_thresholds,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $sslMonitor->is_active,
            'is_public_exposed' => array_key_exists('is_public_exposed', $validated) ? (bool) $validated['is_public_exposed'] : $sslMonitor->is_public_exposed,
        ]);

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'SSL monitor updated.',
            'data' => $this->formatSsl($sslMonitor->fresh()),
        ]);
    }

    public function sslDestroy(SslMonitor $sslMonitor): JsonResponse
    {
        $sslMonitor->delete();
        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json(['message' => 'SSL monitor deleted.']);
    }

    public function sslCheckNow(SslMonitor $sslMonitor): JsonResponse
    {
        $history = $this->sslService->check($sslMonitor);

        return response()->json([
            'message' => 'SSL certificate inspection completed.',
            'data' => $this->formatSsl($sslMonitor->fresh()),
            'latest_check' => [
                'id' => $history->id,
                'status' => $history->status,
                'issuer' => $history->issuer,
                'subject' => $history->subject,
                'expires_at' => $history->expires_at?->toISOString(),
                'days_remaining' => $history->days_remaining,
                'error_message' => $history->error_message,
                'checked_at' => $history->checked_at?->toISOString(),
            ],
        ]);
    }

    public function sslHistory(SslMonitor $sslMonitor): JsonResponse
    {
        $rows = $sslMonitor->histories()->limit(50)->get()->map(static fn ($h): array => [
            'id' => $h->id,
            'status' => $h->status,
            'issuer' => $h->issuer,
            'subject' => $h->subject,
            'expires_at' => $h->expires_at?->toISOString(),
            'days_remaining' => $h->days_remaining,
            'error_message' => $h->error_message,
            'checked_at' => $h->checked_at?->toISOString(),
        ])->values()->all();

        return response()->json(['data' => $rows]);
    }

    // -------------------------------------------------------------------------
    // Domain Expiry Monitoring
    // -------------------------------------------------------------------------

    public function domainIndex(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');

        $query = DomainMonitor::query()->latest('id');

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $query->where(static function ($q) use ($escaped): void {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('domain', 'like', "%{$escaped}%")
                    ->orWhere('registrar', 'like', "%{$escaped}%");
            });
        }

        if (in_array($status, [
            DomainMonitor::STATUS_PENDING,
            DomainMonitor::STATUS_ACTIVE,
            DomainMonitor::STATUS_EXPIRING_SOON,
            DomainMonitor::STATUS_EXPIRED,
            DomainMonitor::STATUS_UNKNOWN,
            DomainMonitor::STATUS_ERROR,
        ], true)) {
            $query->where('current_status', $status);
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn (DomainMonitor $m): array => $this->formatDomain($m))->values()->all(),
            'meta' => $this->paginationMeta($paginator),
        ]);
    }

    public function domainStore(Request $request): JsonResponse
    {
        $validated = $this->validateDomainPayload($request);
        $domain = $this->sanitizePublicHostname($validated['domain']);
        if ($domain === null) {
            return response()->json([
                'message' => 'Enter a valid public domain name.',
                'errors' => ['domain' => ['Enter a valid public domain name.']],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $manualExpires = isset($validated['manual_expires_at']) && $validated['manual_expires_at'] !== null
            ? Carbon::parse($validated['manual_expires_at'])->utc()
            : null;

        $monitor = DomainMonitor::query()->create([
            'name' => trim($validated['name']),
            'domain' => $domain,
            'check_interval_minutes' => (int) ($validated['check_interval_minutes'] ?? 720),
            'alert_thresholds' => $validated['alert_thresholds'] ?? DomainMonitor::DEFAULT_THRESHOLDS,
            'manual_expires_at' => $manualExpires,
            'effective_expires_at' => $manualExpires,
            'expiry_source' => $manualExpires !== null ? DomainMonitor::SOURCE_MANUAL : DomainMonitor::SOURCE_UNKNOWN,
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'is_public_exposed' => (bool) ($validated['is_public_exposed'] ?? false),
            'next_check_at' => now()->utc(),
        ]);

        if ($request->boolean('run_initial_check', false)) {
            $this->domainService->check($monitor, false);
            $monitor = $monitor->fresh();
        }

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Domain monitor created successfully.',
            'data' => $this->formatDomain($monitor),
        ], Response::HTTP_CREATED);
    }

    public function domainUpdate(Request $request, DomainMonitor $domainMonitor): JsonResponse
    {
        $validated = $this->validateDomainPayload($request);
        $domain = $this->sanitizePublicHostname($validated['domain']);
        if ($domain === null) {
            return response()->json([
                'message' => 'Enter a valid public domain name.',
                'errors' => ['domain' => ['Enter a valid public domain name.']],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $manualExpires = array_key_exists('manual_expires_at', $validated)
            ? ($validated['manual_expires_at'] !== null ? Carbon::parse($validated['manual_expires_at'])->utc() : null)
            : $domainMonitor->manual_expires_at;

        $domainMonitor->update([
            'name' => trim($validated['name']),
            'domain' => $domain,
            'check_interval_minutes' => (int) ($validated['check_interval_minutes'] ?? $domainMonitor->check_interval_minutes),
            'alert_thresholds' => $validated['alert_thresholds'] ?? $domainMonitor->alert_thresholds,
            'manual_expires_at' => $manualExpires,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $domainMonitor->is_active,
            'is_public_exposed' => array_key_exists('is_public_exposed', $validated) ? (bool) $validated['is_public_exposed'] : $domainMonitor->is_public_exposed,
        ]);

        // Re-evaluate effective expiry immediately if manual override changed without requiring RDAP hit
        if (array_key_exists('manual_expires_at', $validated) && $domainMonitor->rdap_expires_at === null) {
            $effective = $manualExpires;
            $days = $effective !== null ? (int) floor(now()->utc()->diffInSeconds($effective, false) / 86400) : null;
            $status = $effective === null
                ? DomainMonitor::STATUS_UNKNOWN
                : ($days <= 0 ? DomainMonitor::STATUS_EXPIRED : ($days <= max($domainMonitor->normalizedThresholds()) ? DomainMonitor::STATUS_EXPIRING_SOON : DomainMonitor::STATUS_ACTIVE));
            $domainMonitor->update([
                'effective_expires_at' => $effective,
                'days_remaining' => $days,
                'expiry_source' => $effective !== null ? DomainMonitor::SOURCE_MANUAL : DomainMonitor::SOURCE_UNKNOWN,
                'current_status' => $status,
            ]);
        }

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Domain monitor updated.',
            'data' => $this->formatDomain($domainMonitor->fresh()),
        ]);
    }

    public function domainDestroy(DomainMonitor $domainMonitor): JsonResponse
    {
        $domainMonitor->delete();
        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json(['message' => 'Domain monitor deleted.']);
    }

    public function domainRefresh(DomainMonitor $domainMonitor): JsonResponse
    {
        $history = $this->domainService->check($domainMonitor, true);

        return response()->json([
            'message' => 'Domain RDAP lookup refreshed.',
            'data' => $this->formatDomain($domainMonitor->fresh()),
            'latest_check' => [
                'id' => $history->id,
                'status' => $history->status,
                'registrar' => $history->registrar,
                'expires_at' => $history->expires_at?->toISOString(),
                'expiry_source' => $history->expiry_source,
                'days_remaining' => $history->days_remaining,
                'error_message' => $history->error_message,
                'checked_at' => $history->checked_at?->toISOString(),
            ],
        ]);
    }

    public function domainHistory(DomainMonitor $domainMonitor): JsonResponse
    {
        $rows = $domainMonitor->histories()->limit(50)->get()->map(static fn ($h): array => [
            'id' => $h->id,
            'status' => $h->status,
            'registrar' => $h->registrar,
            'expires_at' => $h->expires_at?->toISOString(),
            'expiry_source' => $h->expiry_source,
            'days_remaining' => $h->days_remaining,
            'error_message' => $h->error_message,
            'checked_at' => $h->checked_at?->toISOString(),
        ])->values()->all();

        return response()->json(['data' => $rows]);
    }

    // -------------------------------------------------------------------------
    // DNS Record Monitoring
    // -------------------------------------------------------------------------

    public function dnsIndex(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');
        $recordType = strtoupper((string) $request->query('record_type', 'all'));

        $query = DnsMonitor::query()->latest('id');

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $query->where(static function ($q) use ($escaped): void {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('domain', 'like', "%{$escaped}%");
            });
        }

        if (in_array($status, [
            DnsMonitor::STATUS_PENDING,
            DnsMonitor::STATUS_MATCHED,
            DnsMonitor::STATUS_CHANGED,
            DnsMonitor::STATUS_MISSING,
            DnsMonitor::STATUS_ERROR,
        ], true)) {
            $query->where('current_status', $status);
        }

        if (in_array($recordType, DnsMonitor::RECORD_TYPES, true)) {
            $query->where('record_type', $recordType);
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn (DnsMonitor $m): array => $this->formatDns($m))->values()->all(),
            'meta' => $this->paginationMeta($paginator),
        ]);
    }

    public function dnsStore(Request $request): JsonResponse
    {
        $validated = $this->validateDnsPayload($request);
        $domain = $this->sanitizePublicHostname($validated['domain']);
        if ($domain === null) {
            return response()->json([
                'message' => 'Enter a valid public domain name.',
                'errors' => ['domain' => ['Enter a valid public domain name.']],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $recordType = strtoupper($validated['record_type']);
        $expected = DnsMonitoringService::normalizeRecords($validated['expected_values'], $recordType);

        $monitor = DnsMonitor::query()->create([
            'name' => trim($validated['name']),
            'domain' => $domain,
            'record_type' => $recordType,
            'expected_values' => $expected,
            'check_interval_minutes' => (int) ($validated['check_interval_minutes'] ?? 30),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'is_public_exposed' => (bool) ($validated['is_public_exposed'] ?? false),
            'next_check_at' => now()->utc(),
        ]);

        if ($request->boolean('run_initial_check', false)) {
            $this->dnsService->check($monitor);
            $monitor = $monitor->fresh();
        }

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'DNS monitor created successfully.',
            'data' => $this->formatDns($monitor),
        ], Response::HTTP_CREATED);
    }

    public function dnsUpdate(Request $request, DnsMonitor $dnsMonitor): JsonResponse
    {
        $validated = $this->validateDnsPayload($request);
        $domain = $this->sanitizePublicHostname($validated['domain']);
        if ($domain === null) {
            return response()->json([
                'message' => 'Enter a valid public domain name.',
                'errors' => ['domain' => ['Enter a valid public domain name.']],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $recordType = strtoupper($validated['record_type']);
        $expected = DnsMonitoringService::normalizeRecords($validated['expected_values'], $recordType);

        $dnsMonitor->update([
            'name' => trim($validated['name']),
            'domain' => $domain,
            'record_type' => $recordType,
            'expected_values' => $expected,
            'check_interval_minutes' => (int) ($validated['check_interval_minutes'] ?? $dnsMonitor->check_interval_minutes),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $dnsMonitor->is_active,
            'is_public_exposed' => array_key_exists('is_public_exposed', $validated) ? (bool) $validated['is_public_exposed'] : $dnsMonitor->is_public_exposed,
        ]);

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'DNS monitor updated.',
            'data' => $this->formatDns($dnsMonitor->fresh()),
        ]);
    }

    public function dnsDestroy(DnsMonitor $dnsMonitor): JsonResponse
    {
        $dnsMonitor->delete();
        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json(['message' => 'DNS monitor deleted.']);
    }

    public function dnsCheckNow(DnsMonitor $dnsMonitor): JsonResponse
    {
        $history = $this->dnsService->check($dnsMonitor);

        return response()->json([
            'message' => 'DNS resolution check completed.',
            'data' => $this->formatDns($dnsMonitor->fresh()),
            'latest_check' => [
                'id' => $history->id,
                'status' => $history->status,
                'expected_values' => $history->expected_values,
                'actual_values' => $history->actual_values,
                'added_values' => $history->added_values,
                'removed_values' => $history->removed_values,
                'diff_summary' => $history->diff_summary,
                'error_message' => $history->error_message,
                'checked_at' => $history->checked_at?->toISOString(),
            ],
        ]);
    }

    public function dnsAcknowledge(DnsMonitor $dnsMonitor): JsonResponse
    {
        $updated = $this->dnsService->acknowledgeChange($dnsMonitor);

        return response()->json([
            'message' => 'DNS change acknowledged and saved as the new expected baseline.',
            'data' => $this->formatDns($updated),
        ]);
    }

    public function dnsHistory(DnsMonitor $dnsMonitor): JsonResponse
    {
        $rows = $dnsMonitor->histories()->limit(50)->get()->map(static fn ($h): array => [
            'id' => $h->id,
            'status' => $h->status,
            'expected_values' => $h->expected_values ?? [],
            'actual_values' => $h->actual_values ?? [],
            'added_values' => $h->added_values ?? [],
            'removed_values' => $h->removed_values ?? [],
            'diff_summary' => $h->diff_summary,
            'error_message' => $h->error_message,
            'checked_at' => $h->checked_at?->toISOString(),
        ])->values()->all();

        return response()->json(['data' => $rows]);
    }

    // -------------------------------------------------------------------------
    // Performance / Response-Time Intelligence
    // -------------------------------------------------------------------------

    public function performanceOverview(Request $request): JsonResponse
    {
        $range = (string) $request->query('range', '24h');
        if (! in_array($range, ['24h', '7d', '30d'], true)) {
            $range = '24h';
        }

        $monitorId = $request->query('monitor_id');
        $parsedMonitorId = is_numeric($monitorId) ? (int) $monitorId : null;

        return response()->json([
            'data' => $this->performanceService->analyze($range, $parsedMonitorId),
        ]);
    }

    public function updatePerformanceThresholds(Request $request, Monitor $monitor): JsonResponse
    {
        $validated = $request->validate([
            'latency_threshold_ms' => ['required', 'integer', 'min:100', 'max:30000'],
            'latency_consecutive_threshold' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $monitor->update([
            'latency_threshold_ms' => (int) $validated['latency_threshold_ms'],
            'latency_consecutive_threshold' => (int) $validated['latency_consecutive_threshold'],
        ]);

        return response()->json([
            'message' => 'Response-time thresholds updated.',
            'data' => [
                'monitor_id' => $monitor->id,
                'name' => $monitor->name,
                'latency_threshold_ms' => $monitor->latency_threshold_ms,
                'latency_consecutive_threshold' => $monitor->latency_consecutive_threshold,
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // Website Content Monitoring
    // -------------------------------------------------------------------------

    public function contentIndex(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');
        $ruleType = (string) $request->query('rule_type', 'all');

        $query = ContentMonitor::query()->latest('id');

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $query->where(static function ($q) use ($escaped): void {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('url', 'like', "%{$escaped}%");
            });
        }

        if (in_array($status, [
            ContentMonitor::STATUS_PENDING,
            ContentMonitor::STATUS_MATCHED,
            ContentMonitor::STATUS_FAILED,
            ContentMonitor::STATUS_CHANGED,
            ContentMonitor::STATUS_ERROR,
        ], true)) {
            $query->where('current_status', $status);
        }

        if (in_array($ruleType, ContentMonitor::RULE_TYPES, true)) {
            $query->where('rule_type', $ruleType);
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn (ContentMonitor $m): array => $this->formatContent($m))->values()->all(),
            'meta' => $this->paginationMeta($paginator),
        ]);
    }

    public function contentStore(Request $request): JsonResponse
    {
        $validated = $this->validateContentPayload($request);
        $urlError = $this->urlValidator->validate($validated['url']);
        if ($urlError !== null) {
            return response()->json([
                'message' => $urlError,
                'errors' => ['url' => [$urlError]],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $monitor = ContentMonitor::query()->create([
            'monitor_id' => $validated['monitor_id'] ?? null,
            'name' => trim($validated['name']),
            'url' => trim($validated['url']),
            'rule_type' => $validated['rule_type'],
            'expected_value' => isset($validated['expected_value']) ? trim((string) $validated['expected_value']) : null,
            'max_response_bytes' => min(ContentMonitor::MAX_ALLOWED_BYTES, max(1024, (int) ($validated['max_response_bytes'] ?? 262144))),
            'check_interval_minutes' => (int) ($validated['check_interval_minutes'] ?? 15),
            'timeout_seconds' => (int) ($validated['timeout_seconds'] ?? 15),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'is_public_exposed' => (bool) ($validated['is_public_exposed'] ?? false),
            'next_check_at' => now()->utc(),
        ]);

        if ($request->boolean('run_initial_check', false)) {
            $this->contentService->check($monitor);
            $monitor = $monitor->fresh();
        }

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Content monitor created successfully.',
            'data' => $this->formatContent($monitor),
        ], Response::HTTP_CREATED);
    }

    public function contentUpdate(Request $request, ContentMonitor $contentMonitor): JsonResponse
    {
        $validated = $this->validateContentPayload($request);
        $urlError = $this->urlValidator->validate($validated['url']);
        if ($urlError !== null) {
            return response()->json([
                'message' => $urlError,
                'errors' => ['url' => [$urlError]],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $contentMonitor->update([
            'monitor_id' => $validated['monitor_id'] ?? null,
            'name' => trim($validated['name']),
            'url' => trim($validated['url']),
            'rule_type' => $validated['rule_type'],
            'expected_value' => isset($validated['expected_value']) ? trim((string) $validated['expected_value']) : null,
            'max_response_bytes' => min(ContentMonitor::MAX_ALLOWED_BYTES, max(1024, (int) ($validated['max_response_bytes'] ?? $contentMonitor->max_response_bytes))),
            'check_interval_minutes' => (int) ($validated['check_interval_minutes'] ?? $contentMonitor->check_interval_minutes),
            'timeout_seconds' => (int) ($validated['timeout_seconds'] ?? $contentMonitor->timeout_seconds),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $contentMonitor->is_active,
            'is_public_exposed' => array_key_exists('is_public_exposed', $validated) ? (bool) $validated['is_public_exposed'] : $contentMonitor->is_public_exposed,
        ]);

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Content monitor updated.',
            'data' => $this->formatContent($contentMonitor->fresh()),
        ]);
    }

    public function contentDestroy(ContentMonitor $contentMonitor): JsonResponse
    {
        $contentMonitor->delete();
        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json(['message' => 'Content monitor deleted.']);
    }

    public function contentCheckNow(ContentMonitor $contentMonitor): JsonResponse
    {
        $history = $this->contentService->check($contentMonitor);

        return response()->json([
            'message' => 'Content check completed.',
            'data' => $this->formatContent($contentMonitor->fresh()),
            'latest_check' => [
                'id' => $history->id,
                'status' => $history->status,
                'http_status_code' => $history->http_status_code,
                'response_time_ms' => $history->response_time_ms,
                'bytes_read' => $history->bytes_read,
                'content_hash' => $history->content_hash,
                'page_title' => $history->page_title,
                'matched' => (bool) $history->matched,
                'summary' => $history->summary,
                'error_message' => $history->error_message,
                'checked_at' => $history->checked_at?->toISOString(),
            ],
        ]);
    }

    public function contentHistory(ContentMonitor $contentMonitor): JsonResponse
    {
        $rows = $contentMonitor->histories()->limit(50)->get()->map(static fn ($h): array => [
            'id' => $h->id,
            'status' => $h->status,
            'http_status_code' => $h->http_status_code,
            'response_time_ms' => $h->response_time_ms,
            'bytes_read' => $h->bytes_read,
            'content_hash' => $h->content_hash,
            'page_title' => $h->page_title,
            'matched' => (bool) $h->matched,
            'summary' => $h->summary,
            'error_message' => $h->error_message,
            'checked_at' => $h->checked_at?->toISOString(),
        ])->values()->all();

        return response()->json(['data' => $rows]);
    }

    // -------------------------------------------------------------------------
    // Helpers & Validation
    // -------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function validateSslPayload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'hostname' => ['required', 'string', 'min:3', 'max:255'],
            'port' => ['nullable', 'integer', 'in:443'],
            'monitor_id' => ['nullable', 'integer', 'exists:monitors,id'],
            'check_interval_minutes' => ['nullable', 'integer', 'min:15', 'max:1440'],
            'alert_thresholds' => ['nullable', 'array', 'min:1', 'max:10'],
            'alert_thresholds.*' => ['integer', 'min:1', 'max:365'],
            'is_active' => ['nullable', 'boolean'],
            'is_public_exposed' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateDomainPayload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'domain' => ['required', 'string', 'min:3', 'max:255'],
            'check_interval_minutes' => ['nullable', 'integer', 'min:60', 'max:10080'],
            'alert_thresholds' => ['nullable', 'array', 'min:1', 'max:10'],
            'alert_thresholds.*' => ['integer', 'min:1', 'max:365'],
            'manual_expires_at' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
            'is_public_exposed' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateDnsPayload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'domain' => ['required', 'string', 'min:3', 'max:255'],
            'record_type' => ['required', 'string', Rule::in(DnsMonitor::RECORD_TYPES)],
            'expected_values' => ['required', 'array', 'min:1', 'max:50'],
            'expected_values.*' => ['required', 'string', 'min:1', 'max:500'],
            'check_interval_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'is_active' => ['nullable', 'boolean'],
            'is_public_exposed' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateContentPayload(Request $request): array
    {
        $ruleType = (string) $request->input('rule_type', '');
        $expectedRules = $ruleType === ContentMonitor::RULE_CONTENT_CHANGE
            ? ['nullable', 'string', 'max:500']
            : ['required', 'string', 'min:1', 'max:500'];

        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'url' => ['required', 'string', 'max:2048'],
            'monitor_id' => ['nullable', 'integer', 'exists:monitors,id'],
            'rule_type' => ['required', 'string', Rule::in(ContentMonitor::RULE_TYPES)],
            'expected_value' => $expectedRules,
            'max_response_bytes' => ['nullable', 'integer', 'min:1024', 'max:'.ContentMonitor::MAX_ALLOWED_BYTES],
            'check_interval_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'timeout_seconds' => ['nullable', 'integer', 'min:3', 'max:30'],
            'is_active' => ['nullable', 'boolean'],
            'is_public_exposed' => ['nullable', 'boolean'],
        ]);
    }

    private function sanitizePublicHostname(string $raw): ?string
    {
        $trimmed = Str::lower(trim($raw));
        // Strip scheme/path if someone pasted a full URL
        if (str_contains($trimmed, '://')) {
            $parsedHost = parse_url($trimmed, PHP_URL_HOST);
            if (! is_string($parsedHost) || $parsedHost === '') {
                return null;
            }
            $trimmed = Str::lower($parsedHost);
        }

        $trimmed = rtrim(explode('/', $trimmed, 2)[0], '.');
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        // Leverage MonitorUrlValidator so localhost, private, internal, and obfuscated hostnames are rejected uniformly
        $error = $this->urlValidator->validate("https://{$trimmed}");

        return $error === null ? $trimmed : null;
    }

    /**
     * @return array<string, bool>
     */
    private function formatAlertPolicies(NotificationSetting $setting): array
    {
        return [
            'adv_notify_ssl_expiry' => (bool) $setting->adv_notify_ssl_expiry,
            'adv_notify_ssl_errors' => (bool) $setting->adv_notify_ssl_errors,
            'adv_notify_domain_expiry' => (bool) $setting->adv_notify_domain_expiry,
            'adv_notify_dns_changes' => (bool) $setting->adv_notify_dns_changes,
            'adv_notify_slow_response' => (bool) $setting->adv_notify_slow_response,
            'adv_notify_content_failures' => (bool) $setting->adv_notify_content_failures,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSsl(SslMonitor $m): array
    {
        return [
            'id' => $m->id,
            'monitor_id' => $m->monitor_id,
            'name' => $m->name,
            'hostname' => $m->hostname,
            'port' => $m->port,
            'check_interval_minutes' => $m->check_interval_minutes,
            'alert_thresholds' => $m->normalizedThresholds(),
            'is_active' => (bool) $m->is_active,
            'is_public_exposed' => (bool) $m->is_public_exposed,
            'current_status' => $m->current_status,
            'issuer' => $m->issuer,
            'subject' => $m->subject,
            'san_list' => $m->san_list ?? [],
            'valid_from_at' => $m->valid_from_at?->toISOString(),
            'expires_at' => $m->expires_at?->toISOString(),
            'days_remaining' => $m->days_remaining,
            'last_checked_at' => $m->last_checked_at?->toISOString(),
            'next_check_at' => $m->next_check_at?->toISOString(),
            'last_error' => $m->last_error,
            'created_at' => $m->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDomain(DomainMonitor $m): array
    {
        return [
            'id' => $m->id,
            'name' => $m->name,
            'domain' => $m->domain,
            'check_interval_minutes' => $m->check_interval_minutes,
            'alert_thresholds' => $m->normalizedThresholds(),
            'is_active' => (bool) $m->is_active,
            'is_public_exposed' => (bool) $m->is_public_exposed,
            'current_status' => $m->current_status,
            'registrar' => $m->registrar,
            'domain_status' => $m->domain_status ?? [],
            'rdap_expires_at' => $m->rdap_expires_at?->toISOString(),
            'manual_expires_at' => $m->manual_expires_at?->toISOString(),
            'effective_expires_at' => $m->effective_expires_at?->toISOString(),
            'days_remaining' => $m->days_remaining,
            'expiry_source' => $m->expiry_source,
            'last_checked_at' => $m->last_checked_at?->toISOString(),
            'next_check_at' => $m->next_check_at?->toISOString(),
            'last_error' => $m->last_error,
            'created_at' => $m->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDns(DnsMonitor $m): array
    {
        return [
            'id' => $m->id,
            'name' => $m->name,
            'domain' => $m->domain,
            'record_type' => $m->record_type,
            'expected_values' => $m->expected_values ?? [],
            'actual_values' => $m->actual_values ?? [],
            'check_interval_minutes' => $m->check_interval_minutes,
            'is_active' => (bool) $m->is_active,
            'is_public_exposed' => (bool) $m->is_public_exposed,
            'current_status' => $m->current_status,
            'has_unacknowledged_change' => (bool) $m->has_unacknowledged_change,
            'last_changed_at' => $m->last_changed_at?->toISOString(),
            'last_checked_at' => $m->last_checked_at?->toISOString(),
            'next_check_at' => $m->next_check_at?->toISOString(),
            'last_error' => $m->last_error,
            'created_at' => $m->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatContent(ContentMonitor $m): array
    {
        return [
            'id' => $m->id,
            'monitor_id' => $m->monitor_id,
            'name' => $m->name,
            'url' => $m->url,
            'rule_type' => $m->rule_type,
            'expected_value' => $m->expected_value,
            'max_response_bytes' => $m->max_response_bytes,
            'check_interval_minutes' => $m->check_interval_minutes,
            'timeout_seconds' => $m->timeout_seconds,
            'is_active' => (bool) $m->is_active,
            'is_public_exposed' => (bool) $m->is_public_exposed,
            'current_status' => $m->current_status,
            'last_content_hash' => $m->last_content_hash,
            'last_page_title' => $m->last_page_title,
            'last_http_status' => $m->last_http_status,
            'last_response_time_ms' => $m->last_response_time_ms,
            'consecutive_failures' => $m->consecutive_failures,
            'last_checked_at' => $m->last_checked_at?->toISOString(),
            'next_check_at' => $m->next_check_at?->toISOString(),
            'last_error' => $m->last_error,
            'created_at' => $m->created_at?->toISOString(),
        ];
    }

    /**
     * @param  \Illuminate\Contracts\Pagination\LengthAwarePaginator<mixed>  $paginator
     * @return array<string, mixed>
     */
    private function paginationMeta($paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }
}
