<?php

namespace App\Services\StatusPages;

use App\Models\ContentMonitor;
use App\Models\DnsMonitor;
use App\Models\DomainMonitor;
use App\Models\Incident;
use App\Models\IncidentUpdate;
use App\Models\MaintenanceWindow;
use App\Models\MonitorCheck;
use App\Models\SslMonitor;
use App\Models\StatusPage;
use App\Models\StatusPageGroup;
use App\Models\StatusPageService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PublicStatusPageService
{
    public function __construct(
        private readonly StatusAggregationService $aggregator,
    ) {}

    /**
     * Complete sanitized public status overview payload.
     *
     * @return array<string, mixed>
     */
    public function buildStatusPayload(StatusPage $page, bool $isPreview = false): array
    {
        return $this->rememberPublic(
            $page,
            'overview',
            ['preview' => $isPreview],
            $isPreview,
            function () use ($page, $isPreview): array {
                $now = CarbonImmutable::now('UTC');
                $groups = $this->loadVisibleGroupsWithServices($page);
                $visibleServices = $groups->flatMap(static fn (StatusPageGroup $g) => $g->services)->values();
                $visibleMonitorIds = $visibleServices->pluck('monitor_id')->filter()->unique()->values()->all();
                $visibleHeartbeatIds = $visibleServices->pluck('heartbeat_monitor_id')->filter()->unique()->values()->all();
                $serviceNameByMonitor = [];
                $serviceNameByHeartbeat = [];
                foreach ($visibleServices as $service) {
                    $cleanName = PublicTextSanitizer::cleanRequired($service->publicName(), 'Service');
                    if ($service->monitor_id !== null) {
                        $serviceNameByMonitor[$service->monitor_id] = $cleanName;
                    }
                    if ($service->heartbeat_monitor_id !== null) {
                        $serviceNameByHeartbeat[$service->heartbeat_monitor_id] = $cleanName;
                    }
                }

                // Active public maintenance windows
                $publicMaintenances = $page->maintenanceWindows()
                    ->where('is_public', true)
                    ->where('status', '!=', MaintenanceWindow::STATUS_CANCELLED)
                    ->with('services')
                    ->get();

                $activeMaintenances = $publicMaintenances
                    ->filter(static fn (MaintenanceWindow $w): bool => $w->isActiveAt($now))
                    ->values();

                $upcomingMaintenances = $publicMaintenances
                    ->filter(static fn (MaintenanceWindow $w): bool => $w->effectiveStatus($now) === MaintenanceWindow::STATUS_SCHEDULED)
                    ->sortBy('scheduled_start_at')
                    ->values();

                $servicesUnderMaintenance = [];
                $hasGlobalActiveMaintenance = false;
                foreach ($activeMaintenances as $window) {
                    if ($window->services->isEmpty()) {
                        $hasGlobalActiveMaintenance = true;
                    } else {
                        foreach ($window->services as $svc) {
                            $servicesUnderMaintenance[$svc->id] = true;
                        }
                    }
                }

                $allEvaluatedStatuses = [];
                $latestCheckedAt = null;
                $formattedGroups = [];

                foreach ($groups as $group) {
                    $formattedServices = [];

                    foreach ($group->services as $service) {
                        $underMaint = $hasGlobalActiveMaintenance || isset($servicesUnderMaintenance[$service->id]);

                        if ($service->monitor !== null) {
                            $evaluated = $this->aggregator->evaluateService($service->monitor, $underMaint);
                            $allEvaluatedStatuses[] = $evaluated['status'];

                            if ($service->monitor->last_checked_at !== null) {
                                if ($latestCheckedAt === null || $service->monitor->last_checked_at->greaterThan($latestCheckedAt)) {
                                    $latestCheckedAt = $service->monitor->last_checked_at;
                                }
                            }

                            $formattedServices[] = [
                                'id' => $service->id,
                                'service_type' => 'website',
                                'name' => PublicTextSanitizer::cleanRequired($service->publicName(), 'Service'),
                                'description' => PublicTextSanitizer::clean($service->description),
                                'status' => $evaluated['status'],
                                'status_label' => $evaluated['label'],
                                'last_checked_at' => $service->monitor->last_checked_at?->utc()->toISOString(),
                            ];
                        } elseif ($service->heartbeatMonitor !== null) {
                            $evaluated = $this->aggregator->evaluateHeartbeatService($service->heartbeatMonitor, $underMaint);
                            $allEvaluatedStatuses[] = $evaluated['status'];

                            if ($service->heartbeatMonitor->last_heartbeat_at !== null) {
                                if ($latestCheckedAt === null || $service->heartbeatMonitor->last_heartbeat_at->greaterThan($latestCheckedAt)) {
                                    $latestCheckedAt = $service->heartbeatMonitor->last_heartbeat_at;
                                }
                            }

                            $formattedServices[] = [
                                'id' => $service->id,
                                'service_type' => 'heartbeat',
                                'name' => PublicTextSanitizer::cleanRequired($service->publicName(), 'Service'),
                                'description' => PublicTextSanitizer::clean($service->description),
                                'status' => $evaluated['status'],
                                'status_label' => $evaluated['label'],
                                'last_checked_at' => $service->heartbeatMonitor->last_heartbeat_at?->utc()->toISOString(),
                            ];
                        }
                    }

                    if ($formattedServices !== []) {
                        $formattedGroups[] = [
                            'id' => $group->id,
                            'name' => PublicTextSanitizer::cleanRequired($group->name, 'Services'),
                            'description' => PublicTextSanitizer::clean($group->description),
                            'services' => $formattedServices,
                        ];
                    }
                }

                $overall = $this->aggregator->aggregateOverall($allEvaluatedStatuses, $activeMaintenances->isNotEmpty());

                // Active public incidents scoped strictly to assigned visible website & heartbeat monitors
                $activeIncidents = ($visibleMonitorIds === [] && $visibleHeartbeatIds === [])
                    ? []
                    : Incident::query()
                        ->where(static function ($q) use ($visibleMonitorIds, $visibleHeartbeatIds): void {
                            if ($visibleMonitorIds !== []) {
                                $q->whereIn('monitor_id', $visibleMonitorIds);
                            }
                            if ($visibleHeartbeatIds !== []) {
                                $q->orWhereIn('heartbeat_monitor_id', $visibleHeartbeatIds);
                            }
                        })
                        ->where('is_public', true)
                        ->where('status', Incident::STATUS_OPEN)
                        ->with('publicUpdates')
                        ->latest('started_at')
                        ->limit(20)
                        ->get()
                        ->map(fn (Incident $incident): array => $this->formatPublicIncident($incident, $serviceNameByMonitor, $serviceNameByHeartbeat))
                        ->values()
                        ->all();

                $logoUrl = $isPreview ? $page->adminLogoUrl() : $page->publicLogoUrl();

                return [
                    'page' => [
                        'name' => PublicTextSanitizer::cleanRequired($page->name, 'Status'),
                        'slug' => $page->slug,
                        'description' => PublicTextSanitizer::clean($page->description),
                        'organization_name' => PublicTextSanitizer::clean($page->organization_name),
                        'logo_url' => $logoUrl,
                        'brand_primary_color' => $page->brand_primary_color ?: StatusPage::DEFAULT_PRIMARY_COLOR,
                        'brand_accent_color' => $page->brand_accent_color ?: StatusPage::DEFAULT_ACCENT_COLOR,
                        'seo_title' => PublicTextSanitizer::clean($page->seo_title) ?? PublicTextSanitizer::cleanRequired($page->name, 'Status'),
                        'seo_description' => PublicTextSanitizer::clean($page->seo_description) ?? PublicTextSanitizer::clean($page->description),
                        'is_preview' => $isPreview,
                        'is_published' => $page->is_published,
                    ],
                    'overall' => $overall,
                    'service_groups' => $formattedGroups,
                    'advanced_services' => $this->buildSanitizedAdvancedServices(),
                    'active_incidents' => $activeIncidents,
                    'active_maintenance' => $activeMaintenances
                        ->map(fn (MaintenanceWindow $w): array => $this->formatPublicMaintenance($w, $now))
                        ->values()
                        ->all(),
                    'upcoming_maintenance' => $upcomingMaintenances
                        ->take(10)
                        ->map(fn (MaintenanceWindow $w): array => $this->formatPublicMaintenance($w, $now))
                        ->values()
                        ->all(),
                    'degraded_threshold_ms' => (int) config('status_pages.degraded_response_time_ms', 2000),
                    'last_updated_at' => ($latestCheckedAt?->utc() ?? $now)->toISOString(),
                    'refreshed_at' => $now->toISOString(),
                ];
            },
        );
    }

    /**
     * Check-based daily uptime history (7 or 30 days) for visible assigned services.
     * Never fabricates 100% when no checks exist.
     *
     * @return array<string, mixed>
     */
    public function buildHistoryPayload(StatusPage $page, int $days = 30, bool $isPreview = false): array
    {
        $validDays = in_array($days, [7, 30], true) ? $days : 30;

        return $this->rememberPublic(
            $page,
            'history',
            ['days' => $validDays, 'preview' => $isPreview],
            $isPreview,
            function () use ($page, $validDays): array {
                $todayUtc = CarbonImmutable::now('UTC')->startOfDay();
                $startUtc = $todayUtc->subDays($validDays - 1);
                $endUtc = CarbonImmutable::now('UTC');

                $groups = $this->loadVisibleGroupsWithServices($page);
                $visibleServices = $groups->flatMap(static fn (StatusPageGroup $g) => $g->services)->values();
                $monitorIds = $visibleServices->pluck('monitor_id')->filter()->unique()->values()->all();

                $dateKeys = [];
                for ($i = 0; $i < $validDays; $i++) {
                    $dateKeys[] = $startUtc->addDays($i)->format('Y-m-d');
                }

                // Single SQL aggregation grouped by (monitor_id, UTC day)
                $dailyByMonitor = [];
                $overallByDay = [];

                if ($monitorIds !== []) {
                    $driver = DB::connection()->getDriverName();
                    $dayExpr = match ($driver) {
                        'sqlite' => "strftime('%Y-%m-%d', checked_at)",
                        'pgsql' => "to_char(checked_at, 'YYYY-MM-DD')",
                        default => "DATE_FORMAT(checked_at, '%Y-%m-%d')",
                    };

                    $rows = MonitorCheck::query()
                        ->whereIn('monitor_id', $monitorIds)
                        ->whereBetween('checked_at', [$startUtc, $endUtc])
                        ->selectRaw('monitor_id')
                        ->selectRaw("{$dayExpr} as day_key")
                        ->selectRaw('COUNT(*) as total_checks')
                        ->selectRaw("SUM(CASE WHEN status = 'up' THEN 1 ELSE 0 END) as successful_checks")
                        ->groupByRaw("monitor_id, {$dayExpr}")
                        ->get();

                    foreach ($rows as $row) {
                        $mid = (int) $row->monitor_id;
                        $day = (string) $row->day_key;
                        $total = (int) $row->total_checks;
                        $up = (int) $row->successful_checks;

                        $dailyByMonitor[$mid][$day] = ['total' => $total, 'up' => $up];

                        if (! isset($overallByDay[$day])) {
                            $overallByDay[$day] = ['total' => 0, 'up' => 0];
                        }
                        $overallByDay[$day]['total'] += $total;
                        $overallByDay[$day]['up'] += $up;
                    }
                }

                $overallTotal = 0;
                $overallUp = 0;
                $overallDays = [];

                foreach ($dateKeys as $dayKey) {
                    $dayStat = $overallByDay[$dayKey] ?? null;
                    $total = $dayStat['total'] ?? 0;
                    $up = $dayStat['up'] ?? 0;
                    $overallTotal += $total;
                    $overallUp += $up;

                    $overallDays[] = $this->formatHistoryDay($dayKey, $total, $up);
                }

                $serviceHistories = [];
                foreach ($visibleServices as $service) {
                    if ($service->monitor === null) {
                        continue;
                    }

                    $svcTotal = 0;
                    $svcUp = 0;
                    $svcDays = [];

                    foreach ($dateKeys as $dayKey) {
                        $dayStat = $dailyByMonitor[$service->monitor_id][$dayKey] ?? null;
                        $total = $dayStat['total'] ?? 0;
                        $up = $dayStat['up'] ?? 0;
                        $svcTotal += $total;
                        $svcUp += $up;

                        $svcDays[] = $this->formatHistoryDay($dayKey, $total, $up);
                    }

                    $serviceHistories[] = [
                        'service_id' => $service->id,
                        'name' => PublicTextSanitizer::cleanRequired($service->publicName(), 'Service'),
                        'uptime_percent' => $svcTotal > 0 ? round(($svcUp / $svcTotal) * 100, 2) : null,
                        'total_checks' => $svcTotal,
                        'successful_checks' => $svcUp,
                        'days' => $svcDays,
                    ];
                }

                return [
                    'days' => $validDays,
                    'calculation_basis' => 'check_based',
                    'calculation_label' => 'Check-based availability (successful checks / total checks)',
                    'overall_uptime_percent' => $overallTotal > 0 ? round(($overallUp / $overallTotal) * 100, 2) : null,
                    'total_checks' => $overallTotal,
                    'successful_checks' => $overallUp,
                    'daily' => $overallDays,
                    'services' => $serviceHistories,
                ];
            },
        );
    }

    /**
     * Paginated public incident history (active & resolved) scoped to assigned visible monitors.
     *
     * @return array<string, mixed>
     */
    public function buildIncidentsPayload(
        StatusPage $page,
        int $pageNumber = 1,
        int $perPage = 10,
        bool $isPreview = false,
    ): array {
        $safePage = max(1, $pageNumber);
        $safePerPage = max(1, min(50, $perPage));

        return $this->rememberPublic(
            $page,
            'incidents',
            ['page' => $safePage, 'per_page' => $safePerPage, 'preview' => $isPreview],
            $isPreview,
            function () use ($page, $safePage, $safePerPage): array {
                $groups = $this->loadVisibleGroupsWithServices($page);
                $visibleServices = $groups->flatMap(static fn (StatusPageGroup $g) => $g->services)->values();
                $monitorIds = $visibleServices->pluck('monitor_id')->filter()->unique()->values()->all();
                $heartbeatIds = $visibleServices->pluck('heartbeat_monitor_id')->filter()->unique()->values()->all();

                $serviceNameByMonitor = [];
                $serviceNameByHeartbeat = [];
                foreach ($visibleServices as $service) {
                    $cleanName = PublicTextSanitizer::cleanRequired($service->publicName(), 'Service');
                    if ($service->monitor_id !== null) {
                        $serviceNameByMonitor[$service->monitor_id] = $cleanName;
                    }
                    if ($service->heartbeat_monitor_id !== null) {
                        $serviceNameByHeartbeat[$service->heartbeat_monitor_id] = $cleanName;
                    }
                }

                if ($monitorIds === [] && $heartbeatIds === []) {
                    return [
                        'data' => [],
                        'meta' => [
                            'current_page' => 1,
                            'last_page' => 1,
                            'per_page' => $safePerPage,
                            'total' => 0,
                            'from' => null,
                            'to' => null,
                        ],
                    ];
                }

                $paginator = Incident::query()
                    ->where(static function ($q) use ($monitorIds, $heartbeatIds): void {
                        if ($monitorIds !== []) {
                            $q->whereIn('monitor_id', $monitorIds);
                        }
                        if ($heartbeatIds !== []) {
                            $q->orWhereIn('heartbeat_monitor_id', $heartbeatIds);
                        }
                    })
                    ->where('is_public', true)
                    ->with('publicUpdates')
                    ->latest('started_at')
                    ->latest('id')
                    ->paginate($safePerPage, ['*'], 'page', $safePage);

                $items = collect($paginator->items())
                    ->map(fn (Incident $incident): array => $this->formatPublicIncident($incident, $serviceNameByMonitor, $serviceNameByHeartbeat))
                    ->values()
                    ->all();

                return [
                    'data' => $items,
                    'meta' => [
                        'current_page' => $paginator->currentPage(),
                        'last_page' => $paginator->lastPage(),
                        'per_page' => $paginator->perPage(),
                        'total' => $paginator->total(),
                        'from' => $paginator->firstItem(),
                        'to' => $paginator->lastItem(),
                    ],
                ];
            },
        );
    }

    /**
     * Public scheduled, in-progress, and completed maintenance windows.
     *
     * @return array<string, mixed>
     */
    public function buildMaintenancePayload(StatusPage $page, bool $isPreview = false): array
    {
        return $this->rememberPublic(
            $page,
            'maintenance',
            ['preview' => $isPreview],
            $isPreview,
            function () use ($page): array {
                $now = CarbonImmutable::now('UTC');
                $windows = $page->maintenanceWindows()
                    ->where('is_public', true)
                    ->where('status', '!=', MaintenanceWindow::STATUS_CANCELLED)
                    ->with(['services.monitor', 'services.heartbeatMonitor'])
                    ->get();

                $upcoming = [];
                $inProgress = [];
                $completed = [];

                foreach ($windows as $window) {
                    $effective = $window->effectiveStatus($now);
                    $formatted = $this->formatPublicMaintenance($window, $now);

                    if ($effective === MaintenanceWindow::STATUS_IN_PROGRESS) {
                        $inProgress[] = $formatted;
                    } elseif ($effective === MaintenanceWindow::STATUS_SCHEDULED) {
                        $upcoming[] = $formatted;
                    } elseif ($effective === MaintenanceWindow::STATUS_COMPLETED) {
                        $completed[] = $formatted;
                    }
                }

                usort($upcoming, static fn (array $a, array $b): int => strcmp($a['scheduled_start_at'], $b['scheduled_start_at']));

                return [
                    'in_progress' => $inProgress,
                    'upcoming' => $upcoming,
                    'completed' => array_slice($completed, 0, 20),
                ];
            },
        );
    }

    /**
     * Quick overall status summary for admin Status Pages listing.
     *
     * @return array{status: string, label: string, summary: string}
     */
    public function computeOverallForAdmin(StatusPage $page): array
    {
        $now = CarbonImmutable::now('UTC');
        $groups = $page->relationLoaded('groups')
            ? $page->groups->filter(static fn (StatusPageGroup $g): bool => (bool) $g->is_visible)
            : $this->loadVisibleGroupsWithServices($page);

        $visibleServices = $groups
            ->flatMap(static fn (StatusPageGroup $g) => $g->services->filter(static fn (StatusPageService $s): bool => (bool) $s->is_visible))
            ->values();

        $maintenanceCollection = $page->relationLoaded('maintenanceWindows')
            ? $page->maintenanceWindows
            : $page->maintenanceWindows()
                ->where('is_public', true)
                ->where('status', '!=', MaintenanceWindow::STATUS_CANCELLED)
                ->with('services')
                ->get();

        $activeMaintenances = $maintenanceCollection
            ->filter(static fn (MaintenanceWindow $w): bool => $w->is_public && $w->status !== MaintenanceWindow::STATUS_CANCELLED && $w->isActiveAt($now));

        $servicesUnderMaintenance = [];
        $hasGlobalMaint = false;
        foreach ($activeMaintenances as $window) {
            if ($window->services->isEmpty()) {
                $hasGlobalMaint = true;
            } else {
                foreach ($window->services as $svc) {
                    $servicesUnderMaintenance[$svc->id] = true;
                }
            }
        }

        $statuses = [];
        foreach ($visibleServices as $service) {
            $underMaint = $hasGlobalMaint || isset($servicesUnderMaintenance[$service->id]);
            if ($service->monitor !== null) {
                $statuses[] = $this->aggregator->evaluateService($service->monitor, $underMaint)['status'];
            } elseif ($service->heartbeatMonitor !== null) {
                $statuses[] = $this->aggregator->evaluateHeartbeatService($service->heartbeatMonitor, $underMaint)['status'];
            }
        }

        return $this->aggregator->aggregateOverall($statuses, $activeMaintenances->isNotEmpty());
    }

    /**
     * @return Collection<int, StatusPageGroup>
     */
    private function loadVisibleGroupsWithServices(StatusPage $page): Collection
    {
        return $page->groups()
            ->where('is_visible', true)
            ->with([
                'services' => static function ($query): void {
                    $query
                        ->where('is_visible', true)
                        ->where(static function ($sub): void {
                            $sub->whereHas('monitor')->orWhereHas('heartbeatMonitor');
                        })
                        ->with(['monitor', 'heartbeatMonitor'])
                        ->orderBy('display_order')
                        ->orderBy('id');
                },
            ])
            ->get();
    }

    /**
     * Strictly sanitized public incident DTO — NEVER exposes internal error messages, private URLs, or heartbeat tokens.
     *
     * @param  array<int, string>  $serviceNameByMonitor
     * @param  array<int, string>  $serviceNameByHeartbeat
     * @return array<string, mixed>
     */
    private function formatPublicIncident(
        Incident $incident,
        array $serviceNameByMonitor,
        array $serviceNameByHeartbeat = [],
    ): array {
        $serviceName = ($incident->monitor_id !== null ? ($serviceNameByMonitor[$incident->monitor_id] ?? null) : null)
            ?? ($incident->heartbeat_monitor_id !== null ? ($serviceNameByHeartbeat[$incident->heartbeat_monitor_id] ?? null) : null)
            ?? 'Monitored Service';
        $safeTitle = PublicTextSanitizer::clean($incident->public_title)
            ?? "Service disruption affecting {$serviceName}";

        return [
            'id' => $incident->id,
            'service_name' => $serviceName,
            'title' => $safeTitle,
            'description' => PublicTextSanitizer::clean($incident->public_description),
            'resolution_message' => PublicTextSanitizer::clean($incident->public_resolution_message),
            'status' => $incident->status,
            'started_at' => $incident->started_at->utc()->toISOString(),
            'resolved_at' => $incident->resolved_at?->utc()->toISOString(),
            'duration_seconds' => $incident->durationSeconds(),
            'updates' => $incident->publicUpdates
                ->map(static fn (IncidentUpdate $update): array => [
                    'id' => $update->id,
                    'status' => $update->status,
                    'message' => PublicTextSanitizer::cleanRequired($update->message),
                    'created_at' => $update->created_at?->utc()->toISOString(),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPublicMaintenance(MaintenanceWindow $window, CarbonImmutable $now): array
    {
        $tz = $window->timezone ?: 'UTC';
        $affectedServices = $window->services
            ->filter(static fn (StatusPageService $svc): bool => $svc->is_visible)
            ->map(static fn (StatusPageService $svc): array => [
                'id' => $svc->id,
                'name' => PublicTextSanitizer::cleanRequired($svc->publicName(), 'Service'),
            ])
            ->values()
            ->all();

        return [
            'id' => $window->id,
            'title' => PublicTextSanitizer::cleanRequired($window->title, 'Scheduled Maintenance'),
            'description' => PublicTextSanitizer::clean($window->description),
            'status' => $window->effectiveStatus($now),
            'timezone' => $tz,
            'scheduled_start_at' => $window->scheduled_start_at->utc()->toISOString(),
            'scheduled_end_at' => $window->scheduled_end_at->utc()->toISOString(),
            'scheduled_start_display' => $window->scheduled_start_at->copy()->setTimezone($tz)->format('M j, Y H:i T'),
            'scheduled_end_display' => $window->scheduled_end_at->copy()->setTimezone($tz)->format('M j, Y H:i T'),
            'affected_services' => $affectedServices,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatHistoryDay(string $dateKey, int $total, int $up): array
    {
        $uptimePercent = $total > 0 ? round(($up / $total) * 100, 2) : null;
        $status = 'no_data';
        if ($uptimePercent !== null) {
            if ($uptimePercent >= 99.9) {
                $status = 'operational';
            } elseif ($uptimePercent >= 95.0) {
                $status = 'degraded';
            } else {
                $status = 'outage';
            }
        }

        return [
            'date' => $dateKey,
            'uptime_percent' => $uptimePercent,
            'total_checks' => $total,
            'successful_checks' => $up,
            'failed_checks' => max(0, $total - $up),
            'status' => $status,
        ];
    }

    /**
     * @template T
     *
     * @param  array<string, mixed>  $params
     * @param  callable(): T  $callback
     * @return T
     */
    private function rememberPublic(
        StatusPage $page,
        string $section,
        array $params,
        bool $bypassCache,
        callable $callback,
    ): mixed {
        $ttl = (int) config('status_pages.cache_ttl_seconds', 30);
        if ($bypassCache || $ttl <= 0) {
            return $callback();
        }

        $version = StatusPageCacheVersion::current();
        $hash = md5(json_encode($params));
        $key = "uptimewatch:status_page:v{$version}:{$page->id}:{$section}:{$hash}";

        return Cache::remember($key, now()->addSeconds($ttl), $callback);
    }

    /**
     * Strictly sanitized summary of advanced monitors explicitly opted-in for public exposure.
     * NEVER exposes TXT records, raw HTML, private URLs, SANs, registrar info, or internal error messages.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildSanitizedAdvancedServices(): array
    {
        $items = [];

        foreach (SslMonitor::query()->where('is_active', true)->where('is_public_exposed', true)->orderBy('name')->get() as $ssl) {
            [$status, $label] = match ($ssl->current_status) {
                SslMonitor::STATUS_VALID => ['operational', 'Certificate Valid'],
                SslMonitor::STATUS_EXPIRING_SOON => ['degraded_performance', 'Expiring Soon'],
                SslMonitor::STATUS_EXPIRED, SslMonitor::STATUS_INVALID, SslMonitor::STATUS_ERROR => ['partial_outage', 'Certificate Issue'],
                default => ['unknown', 'Pending Check'],
            };

            $items[] = [
                'id' => "ssl-{$ssl->id}",
                'category' => 'ssl',
                'name' => PublicTextSanitizer::cleanRequired($ssl->name, 'SSL Check'),
                'status' => $status,
                'status_label' => $label,
                'last_checked_at' => $ssl->last_checked_at?->utc()->toISOString(),
            ];
        }

        foreach (DomainMonitor::query()->where('is_active', true)->where('is_public_exposed', true)->orderBy('name')->get() as $domain) {
            [$status, $label] = match ($domain->current_status) {
                DomainMonitor::STATUS_ACTIVE => ['operational', 'Domain Active'],
                DomainMonitor::STATUS_EXPIRING_SOON => ['degraded_performance', 'Renewal Due Soon'],
                DomainMonitor::STATUS_EXPIRED => ['partial_outage', 'Domain Expired'],
                default => ['unknown', 'Status Unknown'],
            };

            $items[] = [
                'id' => "domain-{$domain->id}",
                'category' => 'domain',
                'name' => PublicTextSanitizer::cleanRequired($domain->name, 'Domain Check'),
                'status' => $status,
                'status_label' => $label,
                'last_checked_at' => $domain->last_checked_at?->utc()->toISOString(),
            ];
        }

        foreach (DnsMonitor::query()->where('is_active', true)->where('is_public_exposed', true)->orderBy('name')->get() as $dns) {
            [$status, $label] = match ($dns->current_status) {
                DnsMonitor::STATUS_MATCHED => ['operational', 'DNS Verified'],
                DnsMonitor::STATUS_CHANGED => ['degraded_performance', 'DNS Change Detected'],
                DnsMonitor::STATUS_MISSING, DnsMonitor::STATUS_ERROR => ['partial_outage', 'DNS Issue'],
                default => ['unknown', 'Pending Check'],
            };

            $items[] = [
                'id' => "dns-{$dns->id}",
                'category' => 'dns',
                'name' => PublicTextSanitizer::cleanRequired($dns->name, 'DNS Check'),
                'status' => $status,
                'status_label' => $label,
                'last_checked_at' => $dns->last_checked_at?->utc()->toISOString(),
            ];
        }

        foreach (ContentMonitor::query()->where('is_active', true)->where('is_public_exposed', true)->orderBy('name')->get() as $content) {
            [$status, $label] = match ($content->current_status) {
                ContentMonitor::STATUS_MATCHED => ['operational', 'Content Verified'],
                ContentMonitor::STATUS_CHANGED => ['degraded_performance', 'Content Changed'],
                ContentMonitor::STATUS_FAILED, ContentMonitor::STATUS_ERROR => ['partial_outage', 'Content Check Failing'],
                default => ['unknown', 'Pending Check'],
            };

            $items[] = [
                'id' => "content-{$content->id}",
                'category' => 'content',
                'name' => PublicTextSanitizer::cleanRequired($content->name, 'Content Check'),
                'status' => $status,
                'status_label' => $label,
                'last_checked_at' => $content->last_checked_at?->utc()->toISOString(),
            ];
        }

        return $items;
    }
}
