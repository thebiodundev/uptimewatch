<?php

namespace App\Services\Reports;

use App\Models\AdvancedMonitoringIncident;
use App\Models\ContentMonitor;
use App\Models\DnsMonitor;
use App\Models\DomainMonitor;
use App\Models\HeartbeatEvent;
use App\Models\HeartbeatMonitor;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\Setting;
use App\Models\SslMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ReportAnalyticsService
{
    /**
     * Consolidated overview report across all monitors or a single monitor.
     *
     * @return array<string, mixed>
     */
    public function overview(
        ReportDateRange $range,
        ?Monitor $monitor = null,
        ?float $slaTargetOverride = null,
    ): array {
        return $this->rememberSafe(
            'overview',
            $range,
            $monitor,
            $slaTargetOverride,
            function () use ($range, $monitor, $slaTargetOverride): array {
                $monitors = $this->resolveScopeMonitors($monitor);
                $monitorIds = $monitors->pluck('id')->all();

                $perMonitorStats = $this->aggregateChecksByMonitor($monitorIds, $range);
                $incidents = $this->fetchOverlappingIncidents($monitorIds, $range);

                $summary = $this->buildSummaryMetrics($perMonitorStats, $incidents);
                $responseTimes = $this->buildResponseTimeAnalytics($monitorIds, $range, $monitors, $perMonitorStats);
                $incidentAnalytics = $this->buildIncidentAnalytics($incidents, $monitors, $perMonitorStats, $range);
                $sla = $this->buildSlaTracking($monitors, $perMonitorStats, $incidents, $range, $monitor, $slaTargetOverride);
                $trends = $this->buildTrends($monitorIds, $range);
                $monitorBreakdown = $this->buildMonitorPerformanceRows($monitors, $perMonitorStats, $incidents, $range, $sla['effective_target_percent']);
                $heartbeats = $monitor === null ? $this->buildHeartbeatAnalytics($range) : null;
                $advancedMonitoring = $monitor === null ? $this->buildAdvancedMonitoringAnalytics($range) : null;

                return [
                    'meta' => $this->buildMeta($range, $monitor),
                    'summary' => [
                        ...$summary,
                        'average_response_time_ms' => $responseTimes['average_ms'],
                        'previous_average_response_time_ms' => $responseTimes['comparison']['previous_average_ms'],
                        'response_time_delta_ms' => $responseTimes['comparison']['delta_ms'],
                        'response_time_delta_percent' => $responseTimes['comparison']['delta_percent'],
                        'total_downtime_seconds' => $incidentAnalytics['total_downtime_seconds'],
                        'monitors_in_scope' => $monitors->count(),
                        'monitors_with_checks' => count($perMonitorStats),
                    ],
                    'uptime' => [
                        'overall_uptime_percent' => $summary['overall_uptime_percent'],
                        'total_checks' => $summary['total_checks'],
                        'successful_checks' => $summary['successful_checks'],
                        'failed_checks' => $summary['failed_checks'],
                        'has_data' => $summary['total_checks'] > 0,
                        'monitor_ranking' => $monitorBreakdown,
                    ],
                    'response_times' => $responseTimes,
                    'incidents' => $incidentAnalytics,
                    'sla' => $sla,
                    'trends' => $trends,
                    'monitors' => $monitorBreakdown,
                    'heartbeats' => $heartbeats,
                    'advanced_monitoring' => $advancedMonitoring,
                ];
            },
        );
    }

    /**
     * Uptime-focused report with optional monitor pagination.
     *
     * @return array<string, mixed>
     */
    public function uptimeReport(
        ReportDateRange $range,
        ?Monitor $monitor = null,
        int $page = 1,
        int $perPage = 15,
    ): array {
        $monitors = $this->resolveScopeMonitors($monitor);
        $monitorIds = $monitors->pluck('id')->all();
        $perMonitorStats = $this->aggregateChecksByMonitor($monitorIds, $range);
        $incidents = $this->fetchOverlappingIncidents($monitorIds, $range);
        $summary = $this->buildSummaryMetrics($perMonitorStats, $incidents);
        $trends = $this->buildTrends($monitorIds, $range);
        $globalTarget = Setting::globalSlaTarget();
        $rows = $this->buildMonitorPerformanceRows($monitors, $perMonitorStats, $incidents, $range, $globalTarget);

        $paginated = $this->paginateArray($rows, $page, $perPage);

        return [
            'meta' => $this->buildMeta($range, $monitor),
            'summary' => [
                'overall_uptime_percent' => $summary['overall_uptime_percent'],
                'total_checks' => $summary['total_checks'],
                'successful_checks' => $summary['successful_checks'],
                'failed_checks' => $summary['failed_checks'],
                'monitors_in_scope' => $monitors->count(),
                'monitors_with_checks' => count($perMonitorStats),
                'has_data' => $summary['total_checks'] > 0,
            ],
            'trends' => $trends['uptime'],
            'monitors' => $paginated['data'],
            'pagination' => $paginated['meta'],
        ];
    }

    /**
     * Response-time analytics report including percentiles & previous-period comparison.
     *
     * @return array<string, mixed>
     */
    public function responseTimesReport(ReportDateRange $range, ?Monitor $monitor = null): array
    {
        return $this->rememberSafe(
            'response_times',
            $range,
            $monitor,
            null,
            function () use ($range, $monitor): array {
                $monitors = $this->resolveScopeMonitors($monitor);
                $monitorIds = $monitors->pluck('id')->all();
                $perMonitorStats = $this->aggregateChecksByMonitor($monitorIds, $range);
                $responseTimes = $this->buildResponseTimeAnalytics($monitorIds, $range, $monitors, $perMonitorStats);
                $trends = $this->buildTrends($monitorIds, $range);

                return [
                    'meta' => $this->buildMeta($range, $monitor),
                    'metrics' => $responseTimes,
                    'trends' => $trends['response_times'],
                ];
            },
        );
    }

    /**
     * Incident analytics report with paginated incident records.
     *
     * @return array<string, mixed>
     */
    public function incidentsReport(
        ReportDateRange $range,
        ?Monitor $monitor = null,
        int $page = 1,
        int $perPage = 15,
    ): array {
        $monitors = $this->resolveScopeMonitors($monitor);
        $monitorIds = $monitors->pluck('id')->all();
        $perMonitorStats = $this->aggregateChecksByMonitor($monitorIds, $range);
        $incidents = $this->fetchOverlappingIncidents($monitorIds, $range);
        $analytics = $this->buildIncidentAnalytics($incidents, $monitors, $perMonitorStats, $range);

        $incidentItems = $incidents
            ->map(fn (Incident $incident): array => $this->formatIncidentRow($incident, $range))
            ->values()
            ->all();

        $paginated = $this->paginateArray($incidentItems, $page, $perPage);

        return [
            'meta' => $this->buildMeta($range, $monitor),
            'summary' => $analytics,
            'incidents' => $paginated['data'],
            'pagination' => $paginated['meta'],
        ];
    }

    /**
     * SLA tracking report (global + per-monitor compliance and downtime budgets).
     *
     * @return array<string, mixed>
     */
    public function slaReport(
        ReportDateRange $range,
        ?Monitor $monitor = null,
        ?float $slaTargetOverride = null,
    ): array {
        return $this->rememberSafe(
            'sla',
            $range,
            $monitor,
            $slaTargetOverride,
            function () use ($range, $monitor, $slaTargetOverride): array {
                $monitors = $this->resolveScopeMonitors($monitor);
                $monitorIds = $monitors->pluck('id')->all();
                $perMonitorStats = $this->aggregateChecksByMonitor($monitorIds, $range);
                $incidents = $this->fetchOverlappingIncidents($monitorIds, $range);

                return [
                    'meta' => $this->buildMeta($range, $monitor),
                    'sla' => $this->buildSlaTracking($monitors, $perMonitorStats, $incidents, $range, $monitor, $slaTargetOverride),
                ];
            },
        );
    }

    /**
     * Availability & latency trend series only.
     *
     * @return array<string, mixed>
     */
    public function availabilityTrends(ReportDateRange $range, ?Monitor $monitor = null): array
    {
        return $this->rememberSafe(
            'trends',
            $range,
            $monitor,
            null,
            function () use ($range, $monitor): array {
                $monitors = $this->resolveScopeMonitors($monitor);
                $monitorIds = $monitors->pluck('id')->all();

                return [
                    'meta' => $this->buildMeta($range, $monitor),
                    'trends' => $this->buildTrends($monitorIds, $range),
                ];
            },
        );
    }

    /**
     * Detailed single-monitor report including paginated check history & incident history.
     *
     * @return array<string, mixed>
     */
    public function monitorDetailReport(
        Monitor $monitor,
        ReportDateRange $range,
        ?float $slaTargetOverride = null,
        int $checksPage = 1,
        int $checksPerPage = 15,
        int $incidentsPage = 1,
        int $incidentsPerPage = 10,
    ): array {
        $overview = $this->overview($range, $monitor, $slaTargetOverride);

        $checksPaginator = MonitorCheck::query()
            ->where('monitor_id', $monitor->id)
            ->whereBetween('checked_at', [$range->startUtc, $range->endUtc])
            ->latest('checked_at')
            ->latest('id')
            ->paginate($checksPerPage, ['*'], 'checks_page', $checksPage);

        $checks = collect($checksPaginator->items())->map(
            static fn (MonitorCheck $check): array => [
                'id' => $check->id,
                'status' => $check->status,
                'http_status_code' => $check->http_status_code,
                'response_time_ms' => $check->response_time_ms,
                'error_message' => $check->error_message,
                'checked_at' => $check->checked_at->toISOString(),
            ],
        )->values()->all();

        $incidents = $this->fetchOverlappingIncidents([$monitor->id], $range);
        $formattedIncidents = $incidents
            ->map(fn (Incident $incident): array => $this->formatIncidentRow($incident, $range))
            ->values()
            ->all();
        $incidentsPaginated = $this->paginateArray($formattedIncidents, $incidentsPage, $incidentsPerPage);

        return [
            'meta' => $overview['meta'],
            'monitor' => [
                'id' => $monitor->id,
                'name' => $monitor->name,
                'url' => $monitor->url,
                'description' => $monitor->description,
                'is_active' => $monitor->is_active,
                'current_status' => $monitor->current_status ?? Monitor::STATUS_UNKNOWN,
                'check_interval' => $monitor->check_interval,
                'timeout' => $monitor->timeout,
                'expected_status_codes' => $monitor->expected_status_codes,
                'sla_target_percent' => $monitor->sla_target_percent !== null
                    ? round((float) $monitor->sla_target_percent, 3)
                    : null,
                'last_checked_at' => $monitor->last_checked_at?->toISOString(),
                'last_response_time_ms' => $monitor->last_response_time_ms,
                'last_http_status' => $monitor->last_http_status,
            ],
            'summary' => $overview['summary'],
            'response_times' => $overview['response_times'],
            'incidents_summary' => $overview['incidents'],
            'sla' => $overview['sla'],
            'advanced_monitoring' => $overview['advanced_monitoring'],
            'trends' => $overview['trends'],
            'recent_checks' => [
                'data' => $checks,
                'meta' => [
                    'current_page' => $checksPaginator->currentPage(),
                    'last_page' => $checksPaginator->lastPage(),
                    'per_page' => $checksPaginator->perPage(),
                    'total' => $checksPaginator->total(),
                    'from' => $checksPaginator->firstItem(),
                    'to' => $checksPaginator->lastItem(),
                ],
            ],
            'incident_history' => [
                'data' => $incidentsPaginated['data'],
                'meta' => $incidentsPaginated['meta'],
            ],
        ];
    }

    /**
     * Build data tailored for PDF rendering (respecting bounded row limits).
     *
     * @return array<string, mixed>
     */
    public function pdfPayload(
        ReportDateRange $range,
        ?Monitor $monitor = null,
        ?float $slaTargetOverride = null,
    ): array {
        $overview = $this->overview($range, $monitor, $slaTargetOverride);
        $monitors = $this->resolveScopeMonitors($monitor);
        $monitorIds = $monitors->pluck('id')->all();

        $maxMonitors = max(1, (int) config('reports.exports.max_pdf_monitors', 100));
        $maxIncidents = max(1, (int) config('reports.exports.max_pdf_incidents', 100));
        $maxTrendPoints = max(10, (int) config('reports.exports.max_pdf_trend_points', 120));

        $allIncidents = $this->fetchOverlappingIncidents($monitorIds, $range);
        $formattedIncidents = $allIncidents
            ->take($maxIncidents)
            ->map(fn (Incident $incident): array => $this->formatIncidentRow($incident, $range))
            ->values()
            ->all();

        $monitorRows = array_slice($overview['monitors'], 0, $maxMonitors);
        $uptimeTrend = array_slice($overview['trends']['uptime'], -$maxTrendPoints);
        $responseTrend = array_slice($overview['trends']['response_times'], -$maxTrendPoints);

        return [
            'generated_at_display' => now()->setTimezone($range->displayTimezone)->format('Y-m-d H:i:s T'),
            'range' => $range->toArray(),
            'monitor' => $monitor ? [
                'id' => $monitor->id,
                'name' => $monitor->name,
                'url' => $monitor->url,
                'is_active' => $monitor->is_active,
                'current_status' => $monitor->current_status ?? Monitor::STATUS_UNKNOWN,
                'check_interval' => $monitor->check_interval,
                'sla_target_percent' => $monitor->sla_target_percent,
            ] : null,
            'summary' => $overview['summary'],
            'response_times' => $overview['response_times'],
            'incidents_summary' => $overview['incidents'],
            'sla' => $overview['sla'],
            'advanced_monitoring' => $overview['advanced_monitoring'],
            'trends' => [
                'granularity' => $overview['trends']['granularity'],
                'uptime' => $uptimeTrend,
                'response_times' => $responseTrend,
            ],
            'monitors' => $monitorRows,
            'monitors_truncated' => count($overview['monitors']) > $maxMonitors,
            'incidents' => $formattedIncidents,
            'incidents_truncated' => $allIncidents->count() > $maxIncidents,
        ];
    }

    /**
     * @return Collection<int, Monitor>
     */
    public function resolveScopeMonitors(?Monitor $monitor = null): Collection
    {
        if ($monitor !== null) {
            return collect([$monitor]);
        }

        return Monitor::query()->orderBy('name')->get();
    }

    /**
     * Single SQL aggregation query grouped by monitor_id (no unbounded PHP memory loading).
     *
     * @param  array<int, int>  $monitorIds
     * @return array<int, array{total: int, successful: int, failed: int, avg_rt: ?float, min_rt: ?int, max_rt: ?int, rt_samples: int}>
     */
    public function aggregateChecksByMonitor(array $monitorIds, ReportDateRange $range): array
    {
        if ($monitorIds === []) {
            return [];
        }

        $rows = MonitorCheck::query()
            ->whereIn('monitor_id', $monitorIds)
            ->whereBetween('checked_at', [$range->startUtc, $range->endUtc])
            ->selectRaw('monitor_id')
            ->selectRaw('COUNT(*) as total_checks')
            ->selectRaw("SUM(CASE WHEN status = 'up' THEN 1 ELSE 0 END) as successful_checks")
            ->selectRaw("SUM(CASE WHEN status = 'down' THEN 1 ELSE 0 END) as failed_checks")
            ->selectRaw('AVG(response_time_ms) as avg_rt')
            ->selectRaw('MIN(response_time_ms) as min_rt')
            ->selectRaw('MAX(response_time_ms) as max_rt')
            ->selectRaw('COUNT(response_time_ms) as rt_samples')
            ->groupBy('monitor_id')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->monitor_id] = [
                'total' => (int) $row->total_checks,
                'successful' => (int) $row->successful_checks,
                'failed' => (int) $row->failed_checks,
                'avg_rt' => $row->avg_rt !== null ? (float) $row->avg_rt : null,
                'min_rt' => $row->min_rt !== null ? (int) $row->min_rt : null,
                'max_rt' => $row->max_rt !== null ? (int) $row->max_rt : null,
                'rt_samples' => (int) $row->rt_samples,
            ];
        }

        return $result;
    }

    /**
     * Fetch incidents overlapping [$range->startUtc, $range->endUtc], each counted once.
     *
     * @param  array<int, int>  $monitorIds
     * @return Collection<int, Incident>
     */
    public function fetchOverlappingIncidents(array $monitorIds, ReportDateRange $range): Collection
    {
        if ($monitorIds === []) {
            return collect();
        }

        return Incident::query()
            ->with('monitor')
            ->whereIn('monitor_id', $monitorIds)
            ->where('started_at', '<=', $range->endUtc)
            ->where(function (Builder $query) use ($range): void {
                $query
                    ->whereNull('resolved_at')
                    ->orWhere('resolved_at', '>=', $range->startUtc);
            })
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  array<int, array{total: int, successful: int, failed: int, avg_rt: ?float, min_rt: ?int, max_rt: ?int, rt_samples: int}>  $perMonitorStats
     * @param  Collection<int, Incident>  $incidents
     * @return array<string, mixed>
     */
    private function buildSummaryMetrics(array $perMonitorStats, Collection $incidents): array
    {
        $totalChecks = 0;
        $successfulChecks = 0;
        $failedChecks = 0;

        foreach ($perMonitorStats as $stats) {
            $totalChecks += $stats['total'];
            $successfulChecks += $stats['successful'];
            $failedChecks += $stats['failed'];
        }

        $overallUptime = $totalChecks > 0
            ? round(($successfulChecks / $totalChecks) * 100, 3)
            : null;

        return [
            'overall_uptime_percent' => $overallUptime,
            'total_checks' => $totalChecks,
            'successful_checks' => $successfulChecks,
            'failed_checks' => $failedChecks,
            'total_incidents' => $incidents->count(),
            'open_incidents' => $incidents->where('status', Incident::STATUS_OPEN)->count(),
            'resolved_incidents' => $incidents->where('status', Incident::STATUS_RESOLVED)->count(),
        ];
    }

    /**
     * @param  array<int, int>  $monitorIds
     * @param  Collection<int, Monitor>  $monitors
     * @param  array<int, array{total: int, successful: int, failed: int, avg_rt: ?float, min_rt: ?int, max_rt: ?int, rt_samples: int}>  $perMonitorStats
     * @return array<string, mixed>
     */
    private function buildResponseTimeAnalytics(
        array $monitorIds,
        ReportDateRange $range,
        Collection $monitors,
        array $perMonitorStats,
    ): array {
        if ($monitorIds === []) {
            return $this->emptyResponseTimeAnalytics();
        }

        $agg = MonitorCheck::query()
            ->whereIn('monitor_id', $monitorIds)
            ->whereBetween('checked_at', [$range->startUtc, $range->endUtc])
            ->whereNotNull('response_time_ms')
            ->selectRaw('COUNT(*) as sample_count')
            ->selectRaw('AVG(response_time_ms) as avg_ms')
            ->selectRaw('MIN(response_time_ms) as min_ms')
            ->selectRaw('MAX(response_time_ms) as max_ms')
            ->first();

        $sampleCount = (int) ($agg->sample_count ?? 0);
        if ($sampleCount === 0) {
            return $this->emptyResponseTimeAnalytics();
        }

        $averageMs = (int) round((float) $agg->avg_ms);
        $minMs = (int) $agg->min_ms;
        $maxMs = (int) $agg->max_ms;

        $p95MinSamples = max(1, (int) config('reports.p95_min_samples', 5));
        $p99MinSamples = max(1, (int) config('reports.p99_min_samples', 20));

        $medianMs = $this->computeSqlPercentile($monitorIds, $range, $sampleCount, 0.50);
        $p95Ms = $sampleCount >= $p95MinSamples
            ? $this->computeSqlPercentile($monitorIds, $range, $sampleCount, 0.95)
            : null;
        $p99Ms = $sampleCount >= $p99MinSamples
            ? $this->computeSqlPercentile($monitorIds, $range, $sampleCount, 0.99)
            : null;

        // Previous period average response time
        $prevAvgRaw = MonitorCheck::query()
            ->whereIn('monitor_id', $monitorIds)
            ->whereBetween('checked_at', [$range->previousStartUtc, $range->previousEndUtc])
            ->whereNotNull('response_time_ms')
            ->avg('response_time_ms');

        $previousAvgMs = $prevAvgRaw !== null ? (int) round((float) $prevAvgRaw) : null;
        $deltaMs = $previousAvgMs !== null ? ($averageMs - $previousAvgMs) : null;
        $deltaPercent = ($previousAvgMs !== null && $previousAvgMs > 0 && $deltaMs !== null)
            ? round(($deltaMs / $previousAvgMs) * 100, 2)
            : null;

        $trendDirection = 'no_data';
        if ($deltaMs !== null) {
            if ($deltaMs < 0) {
                $trendDirection = 'improved';
            } elseif ($deltaMs > 0) {
                $trendDirection = 'degraded';
            } else {
                $trendDirection = 'stable';
            }
        }

        // Slowest monitors (only those with latency samples)
        $slowestMonitors = $monitors
            ->filter(static fn (Monitor $m): bool => isset($perMonitorStats[$m->id]) && $perMonitorStats[$m->id]['avg_rt'] !== null)
            ->map(static function (Monitor $m) use ($perMonitorStats): array {
                $stat = $perMonitorStats[$m->id];

                return [
                    'monitor_id' => $m->id,
                    'name' => $m->name,
                    'url' => $m->url,
                    'average_ms' => (int) round((float) $stat['avg_rt']),
                    'min_ms' => $stat['min_rt'],
                    'max_ms' => $stat['max_rt'],
                    'samples' => $stat['rt_samples'],
                ];
            })
            ->sortByDesc('average_ms')
            ->values()
            ->take(10)
            ->all();

        return [
            'sample_count' => $sampleCount,
            'average_ms' => $averageMs,
            'min_ms' => $minMs,
            'max_ms' => $maxMs,
            'median_ms' => $medianMs,
            'p95_ms' => $p95Ms,
            'p99_ms' => $p99Ms,
            'p95_min_samples' => $p95MinSamples,
            'p99_min_samples' => $p99MinSamples,
            'comparison' => [
                'previous_average_ms' => $previousAvgMs,
                'delta_ms' => $deltaMs,
                'delta_percent' => $deltaPercent,
                'direction' => $trendDirection,
            ],
            'slowest_monitors' => $slowestMonitors,
        ];
    }

    /**
     * Computes exact nearest-rank percentile using O(1) PHP memory via SQL ORDER BY + LIMIT 1 OFFSET k.
     *
     * @param  array<int, int>  $monitorIds
     */
    private function computeSqlPercentile(
        array $monitorIds,
        ReportDateRange $range,
        int $sampleCount,
        float $percentile,
    ): ?int {
        if ($sampleCount <= 0) {
            return null;
        }

        // Nearest-rank index (0-based): ceil(p * N) - 1, clamped to [0, N - 1]
        $offset = max(0, min($sampleCount - 1, (int) ceil($percentile * $sampleCount) - 1));

        $value = MonitorCheck::query()
            ->whereIn('monitor_id', $monitorIds)
            ->whereBetween('checked_at', [$range->startUtc, $range->endUtc])
            ->whereNotNull('response_time_ms')
            ->orderBy('response_time_ms')
            ->offset($offset)
            ->limit(1)
            ->value('response_time_ms');

        return $value !== null ? (int) $value : null;
    }

    /**
     * @param  Collection<int, Incident>  $incidents
     * @param  Collection<int, Monitor>  $monitors
     * @param  array<int, array{total: int, successful: int, failed: int, avg_rt: ?float, min_rt: ?int, max_rt: ?int, rt_samples: int}>  $perMonitorStats
     * @return array<string, mixed>
     */
    private function buildIncidentAnalytics(
        Collection $incidents,
        Collection $monitors,
        array $perMonitorStats,
        ReportDateRange $range,
    ): array {
        $totalIncidents = $incidents->count();
        $openIncidents = 0;
        $resolvedIncidents = 0;
        $totalDowntimeSeconds = 0;
        $longestDowntimeSeconds = 0;

        /** @var array<int, array{incidents: int, open_incidents: int, downtime_seconds: int}> $byMonitor */
        $byMonitor = [];

        foreach ($incidents as $incident) {
            $isOpen = $incident->status === Incident::STATUS_OPEN;
            if ($isOpen) {
                $openIncidents++;
            } else {
                $resolvedIncidents++;
            }

            $windowSeconds = $this->clampedIncidentDurationSeconds($incident, $range);
            $totalDowntimeSeconds += $windowSeconds;
            if ($windowSeconds > $longestDowntimeSeconds) {
                $longestDowntimeSeconds = $windowSeconds;
            }

            $mid = (int) $incident->monitor_id;
            if (! isset($byMonitor[$mid])) {
                $byMonitor[$mid] = ['incidents' => 0, 'open_incidents' => 0, 'downtime_seconds' => 0];
            }

            $byMonitor[$mid]['incidents']++;
            if ($isOpen) {
                $byMonitor[$mid]['open_incidents']++;
            }
            $byMonitor[$mid]['downtime_seconds'] += $windowSeconds;
        }

        $averageDowntimeSeconds = $totalIncidents > 0
            ? (int) round($totalDowntimeSeconds / $totalIncidents)
            : 0;

        $incidentFrequencyPerDay = round($totalIncidents / $range->totalWindowDays(), 2);

        $monitorMap = $monitors->keyBy('id');

        $mostUnreliableMonitors = collect($byMonitor)
            ->map(static function (array $item, int $monitorId) use ($monitorMap, $perMonitorStats): array {
                /** @var ?Monitor $monitor */
                $monitor = $monitorMap->get($monitorId);
                $failedChecks = $perMonitorStats[$monitorId]['failed'] ?? 0;

                return [
                    'monitor_id' => $monitorId,
                    'name' => $monitor?->name ?? "Monitor #{$monitorId}",
                    'url' => $monitor?->url ?? '',
                    'incident_count' => $item['incidents'],
                    'open_incidents' => $item['open_incidents'],
                    'total_downtime_seconds' => $item['downtime_seconds'],
                    'failed_checks' => $failedChecks,
                ];
            })
            ->sort(static function (array $a, array $b): int {
                if ($b['incident_count'] !== $a['incident_count']) {
                    return $b['incident_count'] <=> $a['incident_count'];
                }

                return $b['total_downtime_seconds'] <=> $a['total_downtime_seconds'];
            })
            ->values()
            ->take(10)
            ->all();

        $highestFailureMonitors = $monitors
            ->filter(static fn (Monitor $m): bool => ($perMonitorStats[$m->id]['failed'] ?? 0) > 0)
            ->map(static function (Monitor $m) use ($perMonitorStats, $byMonitor): array {
                $stat = $perMonitorStats[$m->id];

                return [
                    'monitor_id' => $m->id,
                    'name' => $m->name,
                    'url' => $m->url,
                    'failed_checks' => $stat['failed'],
                    'total_checks' => $stat['total'],
                    'incident_count' => $byMonitor[$m->id]['incidents'] ?? 0,
                ];
            })
            ->sortByDesc('failed_checks')
            ->values()
            ->take(10)
            ->all();

        return [
            'total_incidents' => $totalIncidents,
            'open_incidents' => $openIncidents,
            'resolved_incidents' => $resolvedIncidents,
            'total_downtime_seconds' => $totalDowntimeSeconds,
            'average_downtime_seconds' => $averageDowntimeSeconds,
            'longest_downtime_seconds' => $longestDowntimeSeconds,
            'incident_frequency_per_day' => $incidentFrequencyPerDay,
            'most_unreliable_monitors' => $mostUnreliableMonitors,
            'highest_failure_monitors' => $highestFailureMonitors,
        ];
    }

    /**
     * Build consistent SLA metrics with explicit separation between check-based availability
     * and duration-based downtime budgets.
     *
     * @param  Collection<int, Monitor>  $monitors
     * @param  array<int, array{total: int, successful: int, failed: int, avg_rt: ?float, min_rt: ?int, max_rt: ?int, rt_samples: int}>  $perMonitorStats
     * @param  Collection<int, Incident>  $incidents
     * @return array<string, mixed>
     */
    private function buildSlaTracking(
        Collection $monitors,
        array $perMonitorStats,
        Collection $incidents,
        ReportDateRange $range,
        ?Monitor $scopedMonitor,
        ?float $slaTargetOverride,
    ): array {
        $globalTarget = Setting::globalSlaTarget();
        $effectiveTarget = $slaTargetOverride !== null
            ? round($slaTargetOverride, 3)
            : ($scopedMonitor !== null && $scopedMonitor->sla_target_percent !== null
                ? round((float) $scopedMonitor->sla_target_percent, 3)
                : $globalTarget);

        $elapsedSeconds = $range->elapsedWindowSeconds();
        $allowedDowntimeSeconds = (int) floor($elapsedSeconds * (1 - ($effectiveTarget / 100)));

        $totalChecks = 0;
        $successfulChecks = 0;
        foreach ($perMonitorStats as $stat) {
            $totalChecks += $stat['total'];
            $successfulChecks += $stat['successful'];
        }

        $actualAvailability = $totalChecks > 0
            ? round(($successfulChecks / $totalChecks) * 100, 3)
            : null;

        // Group incidents per monitor for merged non-overlapping outage interval calculation
        $incidentsByMonitor = $incidents->groupBy('monitor_id');

        $perMonitorSla = [];
        $achievedMonitors = 0;
        $missedMonitors = 0;
        $insufficientDataMonitors = 0;

        foreach ($monitors as $monitor) {
            $target = $slaTargetOverride !== null
                ? round($slaTargetOverride, 3)
                : ($monitor->sla_target_percent !== null
                    ? round((float) $monitor->sla_target_percent, 3)
                    : $globalTarget);

            $stat = $perMonitorStats[$monitor->id] ?? null;
            $checksTotal = $stat['total'] ?? 0;
            $checksUp = $stat['successful'] ?? 0;

            $monitorAvailability = $checksTotal > 0
                ? round(($checksUp / $checksTotal) * 100, 3)
                : null;

            $monitorAllowedDowntime = (int) floor($elapsedSeconds * (1 - ($target / 100)));
            /** @var Collection<int, Incident> $monitorIncidents */
            $monitorIncidents = $incidentsByMonitor->get($monitor->id, collect());
            $monitorActualDowntime = $this->mergedDowntimeSeconds($monitorIncidents, $range);
            $monitorRemainingBudget = $monitorAllowedDowntime - $monitorActualDowntime;

            $durationBasedAvailability = ($checksTotal > 0 && $elapsedSeconds > 0)
                ? round(max(0.0, (($elapsedSeconds - $monitorActualDowntime) / $elapsedSeconds) * 100), 3)
                : null;

            if ($monitorAvailability === null) {
                $status = 'insufficient_data';
                $insufficientDataMonitors++;
            } elseif ($monitorAvailability >= $target) {
                $status = 'achieved';
                $achievedMonitors++;
            } else {
                $status = 'missed';
                $missedMonitors++;
            }

            $perMonitorSla[] = [
                'monitor_id' => $monitor->id,
                'name' => $monitor->name,
                'url' => $monitor->url,
                'is_active' => $monitor->is_active,
                'target_percent' => $target,
                'uses_custom_target' => $monitor->sla_target_percent !== null && $slaTargetOverride === null,
                'actual_availability_percent' => $monitorAvailability,
                'duration_based_availability_percent' => $durationBasedAvailability,
                'availability_difference_percent' => $monitorAvailability !== null
                    ? round($monitorAvailability - $target, 3)
                    : null,
                'status' => $status,
                'allowed_downtime_seconds' => $monitorAllowedDowntime,
                'actual_downtime_seconds' => $monitorActualDowntime,
                'remaining_downtime_budget_seconds' => $monitorRemainingBudget,
                'total_checks' => $checksTotal,
            ];
        }

        // For overall downtime budget: if single monitor, exact merged outage; if multi-monitor, merged union of incidents across scope
        $overallActualDowntime = $this->mergedDowntimeSeconds($incidents, $range);
        $overallRemainingBudget = $allowedDowntimeSeconds - $overallActualDowntime;
        $overallDurationAvailability = ($totalChecks > 0 && $elapsedSeconds > 0)
            ? round(max(0.0, (($elapsedSeconds - $overallActualDowntime) / $elapsedSeconds) * 100), 3)
            : null;

        if ($actualAvailability === null) {
            $overallStatus = 'insufficient_data';
        } elseif ($actualAvailability >= $effectiveTarget) {
            $overallStatus = 'achieved';
        } else {
            $overallStatus = 'missed';
        }

        $limitations = [];
        if ($totalChecks === 0) {
            $limitations[] = 'No monitoring checks were recorded during this date range; availability and SLA compliance cannot be determined.';
        } elseif ($totalChecks < 10) {
            $limitations[] = "Only {$totalChecks} check(s) exist in this window; duration-based downtime budgets are approximate until sustained check coverage is collected.";
        }
        $limitations[] = 'Actual availability is calculated from eligible checks (successful checks / total checks × 100), while downtime budgets measure recorded incident durations (opened after 2 consecutive failures) clamped to the report window.';

        return [
            'global_target_percent' => $globalTarget,
            'effective_target_percent' => $effectiveTarget,
            'presets' => config('reports.sla_presets', [99.0, 99.5, 99.9, 99.95, 99.99]),
            'min_target_percent' => (float) config('reports.min_sla_target', 50.0),
            'max_target_percent' => (float) config('reports.max_sla_target', 99.999),
            'actual_availability_percent' => $actualAvailability,
            'duration_based_availability_percent' => $overallDurationAvailability,
            'availability_difference_percent' => $actualAvailability !== null
                ? round($actualAvailability - $effectiveTarget, 3)
                : null,
            'status' => $overallStatus,
            'achieved' => $overallStatus === 'achieved',
            'window_seconds' => $elapsedSeconds,
            'allowed_downtime_seconds' => $allowedDowntimeSeconds,
            'actual_downtime_seconds' => $overallActualDowntime,
            'remaining_downtime_budget_seconds' => $overallRemainingBudget,
            'measurement_model' => [
                'availability_basis' => 'check_based',
                'downtime_budget_basis' => 'incident_duration_based',
                'limitations' => $limitations,
            ],
            'summary_counts' => [
                'achieved' => $achievedMonitors,
                'missed' => $missedMonitors,
                'insufficient_data' => $insufficientDataMonitors,
            ],
            'monitors' => $perMonitorSla,
        ];
    }

    /**
     * SQL-aggregated time buckets for Uptime & Response-Time charts (never fabricates empty buckets).
     *
     * @param  array<int, int>  $monitorIds
     * @return array{granularity: string, uptime: array<int, array<string, mixed>>, response_times: array<int, array<string, mixed>>}
     */
    public function buildTrends(array $monitorIds, ReportDateRange $range): array
    {
        if ($monitorIds === []) {
            return [
                'granularity' => $range->granularity,
                'uptime' => [],
                'response_times' => [],
            ];
        }

        $driver = DB::connection()->getDriverName();
        $bucketExpression = $this->sqlBucketExpression($driver, $range->granularity);

        $rows = MonitorCheck::query()
            ->whereIn('monitor_id', $monitorIds)
            ->whereBetween('checked_at', [$range->startUtc, $range->endUtc])
            ->selectRaw("{$bucketExpression} as bucket_key")
            ->selectRaw('COUNT(*) as total_checks')
            ->selectRaw("SUM(CASE WHEN status = 'up' THEN 1 ELSE 0 END) as successful_checks")
            ->selectRaw("SUM(CASE WHEN status = 'down' THEN 1 ELSE 0 END) as failed_checks")
            ->selectRaw('AVG(response_time_ms) as avg_rt')
            ->selectRaw('MIN(response_time_ms) as min_rt')
            ->selectRaw('MAX(response_time_ms) as max_rt')
            ->selectRaw('COUNT(response_time_ms) as rt_samples')
            ->groupByRaw($bucketExpression)
            ->orderByRaw('bucket_key ASC')
            ->get();

        $uptime = [];
        $responseTimes = [];

        foreach ($rows as $row) {
            $bucketKey = (string) $row->bucket_key;
            $bucketCarbon = $this->parseBucketKeyUtc($bucketKey, $range->granularity);
            $localCarbon = $bucketCarbon->setTimezone($range->displayTimezone);

            $label = match ($range->granularity) {
                ReportDateRange::GRANULARITY_HOURLY => $localCarbon->format('M j H:00'),
                ReportDateRange::GRANULARITY_MONTHLY => $localCarbon->format('M Y'),
                default => $localCarbon->format('M j'),
            };

            $total = (int) $row->total_checks;
            $up = (int) $row->successful_checks;
            $down = (int) $row->failed_checks;

            $uptime[] = [
                'bucket' => $bucketKey,
                'timestamp' => $bucketCarbon->toISOString(),
                'label' => $label,
                'uptime_percent' => $total > 0 ? round(($up / $total) * 100, 3) : null,
                'total_checks' => $total,
                'successful_checks' => $up,
                'failed_checks' => $down,
            ];

            if ((int) $row->rt_samples > 0 && $row->avg_rt !== null) {
                $responseTimes[] = [
                    'bucket' => $bucketKey,
                    'timestamp' => $bucketCarbon->toISOString(),
                    'label' => $label,
                    'average_ms' => (int) round((float) $row->avg_rt),
                    'min_ms' => (int) $row->min_rt,
                    'max_ms' => (int) $row->max_rt,
                    'samples' => (int) $row->rt_samples,
                ];
            }
        }

        return [
            'granularity' => $range->granularity,
            'uptime' => $uptime,
            'response_times' => $responseTimes,
        ];
    }

    /**
     * @param  Collection<int, Monitor>  $monitors
     * @param  array<int, array{total: int, successful: int, failed: int, avg_rt: ?float, min_rt: ?int, max_rt: ?int, rt_samples: int}>  $perMonitorStats
     * @param  Collection<int, Incident>  $incidents
     * @return array<int, array<string, mixed>>
     */
    private function buildMonitorPerformanceRows(
        Collection $monitors,
        array $perMonitorStats,
        Collection $incidents,
        ReportDateRange $range,
        float $defaultTarget,
    ): array {
        $incidentsByMonitor = $incidents->groupBy('monitor_id');

        return $monitors
            ->map(function (Monitor $monitor) use ($perMonitorStats, $incidentsByMonitor, $range, $defaultTarget): array {
                $stat = $perMonitorStats[$monitor->id] ?? null;
                $total = $stat['total'] ?? 0;
                $up = $stat['successful'] ?? 0;
                $failed = $stat['failed'] ?? 0;

                $uptimePercent = $total > 0 ? round(($up / $total) * 100, 3) : null;
                /** @var Collection<int, Incident> $monitorIncidents */
                $monitorIncidents = $incidentsByMonitor->get($monitor->id, collect());
                $downtimeSeconds = $this->mergedDowntimeSeconds($monitorIncidents, $range);
                $target = $monitor->sla_target_percent !== null
                    ? round((float) $monitor->sla_target_percent, 3)
                    : $defaultTarget;

                $slaStatus = $uptimePercent === null
                    ? 'insufficient_data'
                    : ($uptimePercent >= $target ? 'achieved' : 'missed');

                return [
                    'monitor_id' => $monitor->id,
                    'name' => $monitor->name,
                    'url' => $monitor->url,
                    'is_active' => $monitor->is_active,
                    'current_status' => $monitor->current_status ?? Monitor::STATUS_UNKNOWN,
                    'uptime_percent' => $uptimePercent,
                    'total_checks' => $total,
                    'successful_checks' => $up,
                    'failed_checks' => $failed,
                    'average_response_time_ms' => $stat !== null && $stat['avg_rt'] !== null
                        ? (int) round($stat['avg_rt'])
                        : null,
                    'min_response_time_ms' => $stat['min_rt'] ?? null,
                    'max_response_time_ms' => $stat['max_rt'] ?? null,
                    'incident_count' => $monitorIncidents->count(),
                    'open_incidents' => $monitorIncidents->where('status', Incident::STATUS_OPEN)->count(),
                    'total_downtime_seconds' => $downtimeSeconds,
                    'sla_target_percent' => $target,
                    'sla_status' => $slaStatus,
                    'last_checked_at' => $monitor->last_checked_at?->toISOString(),
                ];
            })
            ->sort(static function (array $a, array $b): int {
                // Monitors with data first (sorted by uptime descending), then no-data monitors alphabetically
                if ($a['uptime_percent'] === null && $b['uptime_percent'] !== null) {
                    return 1;
                }
                if ($a['uptime_percent'] !== null && $b['uptime_percent'] === null) {
                    return -1;
                }
                if ($a['uptime_percent'] !== null && $b['uptime_percent'] !== null && $a['uptime_percent'] !== $b['uptime_percent']) {
                    return $b['uptime_percent'] <=> $a['uptime_percent'];
                }

                return strcmp($a['name'], $b['name']);
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatIncidentRow(Incident $incident, ReportDateRange $range): array
    {
        $totalDuration = $this->rawIncidentDurationSeconds($incident, $range->evaluationTimeUtc);
        $windowDuration = $this->clampedIncidentDurationSeconds($incident, $range);

        return [
            'id' => $incident->id,
            'monitor_id' => $incident->monitor_id,
            'monitor_name' => $incident->monitor?->name ?? "Monitor #{$incident->monitor_id}",
            'monitor_url' => $incident->monitor?->url,
            'title' => $incident->title,
            'description' => $incident->description,
            'status' => $incident->status,
            'is_ongoing' => $incident->status === Incident::STATUS_OPEN,
            'started_at' => $incident->started_at->toISOString(),
            'resolved_at' => $incident->resolved_at?->toISOString(),
            'duration_seconds' => $totalDuration,
            'window_downtime_seconds' => $windowDuration,
        ];
    }

    private function rawIncidentDurationSeconds(Incident $incident, CarbonImmutable $evaluationTimeUtc): int
    {
        $end = $incident->resolved_at !== null
            ? CarbonImmutable::instance($incident->resolved_at)->utc()
            : $evaluationTimeUtc;

        $start = CarbonImmutable::instance($incident->started_at)->utc();

        return max(0, (int) $start->diffInSeconds($end, false));
    }

    private function clampedIncidentDurationSeconds(Incident $incident, ReportDateRange $range): int
    {
        $start = CarbonImmutable::instance($incident->started_at)->utc();
        $end = $incident->resolved_at !== null
            ? CarbonImmutable::instance($incident->resolved_at)->utc()
            : $range->evaluationTimeUtc;

        $clampedStart = $start->lessThan($range->startUtc) ? $range->startUtc : $start;
        $clampedEnd = $end->greaterThan($range->evaluationTimeUtc) ? $range->evaluationTimeUtc : $end;

        if ($clampedEnd->lessThanOrEqualTo($clampedStart)) {
            return 0;
        }

        return max(0, (int) $clampedStart->diffInSeconds($clampedEnd, false));
    }

    /**
     * Computes merged non-overlapping downtime seconds within [$range->startUtc, $range->evaluationTimeUtc].
     *
     * @param  Collection<int, Incident>  $incidents
     */
    private function mergedDowntimeSeconds(Collection $incidents, ReportDateRange $range): int
    {
        if ($incidents->isEmpty()) {
            return 0;
        }

        /** @var array<int, array{0: int, 1: int}> $intervals */
        $intervals = [];

        foreach ($incidents as $incident) {
            $start = CarbonImmutable::instance($incident->started_at)->utc();
            $end = $incident->resolved_at !== null
                ? CarbonImmutable::instance($incident->resolved_at)->utc()
                : $range->evaluationTimeUtc;

            $clampedStart = $start->lessThan($range->startUtc) ? $range->startUtc : $start;
            $clampedEnd = $end->greaterThan($range->evaluationTimeUtc) ? $range->evaluationTimeUtc : $end;

            if ($clampedEnd->greaterThan($clampedStart)) {
                $intervals[] = [$clampedStart->getTimestamp(), $clampedEnd->getTimestamp()];
            }
        }

        if ($intervals === []) {
            return 0;
        }

        usort($intervals, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $mergedSeconds = 0;
        [$currentStart, $currentEnd] = $intervals[0];

        for ($i = 1, $count = count($intervals); $i < $count; $i++) {
            [$nextStart, $nextEnd] = $intervals[$i];
            if ($nextStart <= $currentEnd) {
                $currentEnd = max($currentEnd, $nextEnd);
            } else {
                $mergedSeconds += ($currentEnd - $currentStart);
                $currentStart = $nextStart;
                $currentEnd = $nextEnd;
            }
        }

        $mergedSeconds += ($currentEnd - $currentStart);

        return max(0, $mergedSeconds);
    }

    private function sqlBucketExpression(string $driver, string $granularity): string
    {
        if ($driver === 'sqlite') {
            return match ($granularity) {
                ReportDateRange::GRANULARITY_HOURLY => "strftime('%Y-%m-%d %H:00:00', checked_at)",
                ReportDateRange::GRANULARITY_MONTHLY => "strftime('%Y-%m-01 00:00:00', checked_at)",
                default => "strftime('%Y-%m-%d 00:00:00', checked_at)",
            };
        }

        if ($driver === 'pgsql') {
            return match ($granularity) {
                ReportDateRange::GRANULARITY_HOURLY => "to_char(checked_at, 'YYYY-MM-DD HH24:00:00')",
                ReportDateRange::GRANULARITY_MONTHLY => "to_char(checked_at, 'YYYY-MM-01 00:00:00')",
                default => "to_char(checked_at, 'YYYY-MM-DD 00:00:00')",
            };
        }

        return match ($granularity) {
            ReportDateRange::GRANULARITY_HOURLY => "DATE_FORMAT(checked_at, '%Y-%m-%d %H:00:00')",
            ReportDateRange::GRANULARITY_MONTHLY => "DATE_FORMAT(checked_at, '%Y-%m-01 00:00:00')",
            default => "DATE_FORMAT(checked_at, '%Y-%m-%d 00:00:00')",
        };
    }

    private function parseBucketKeyUtc(string $bucketKey, string $granularity): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m-d H:i:s', $bucketKey, 'UTC')
                ?? CarbonImmutable::parse($bucketKey, 'UTC');
        } catch (\Throwable) {
            return CarbonImmutable::parse($bucketKey, 'UTC');
        }
    }

    /**
     * Build dedicated external heartbeat availability & incident summary for the date range.
     * Uses real HeartbeatEvent and heartbeat Incident records; never fabricates 100% when no heartbeats exist.
     *
     * @return array<string, mixed>
     */
    private function buildHeartbeatAnalytics(ReportDateRange $range): array
    {
        $heartbeats = HeartbeatMonitor::query()->orderBy('name')->get();
        $hbIds = $heartbeats->pluck('id')->all();

        if ($hbIds === []) {
            return [
                'total_monitors' => 0,
                'active_monitors' => 0,
                'healthy_monitors' => 0,
                'down_monitors' => 0,
                'paused_monitors' => 0,
                'events_received' => 0,
                'total_incidents' => 0,
                'open_incidents' => 0,
                'resolved_incidents' => 0,
                'total_downtime_seconds' => 0,
                'availability_percent' => null,
                'monitors' => [],
            ];
        }

        $eventCounts = HeartbeatEvent::query()
            ->whereIn('heartbeat_monitor_id', $hbIds)
            ->whereBetween('received_at', [$range->startUtc, $range->endUtc])
            ->selectRaw('heartbeat_monitor_id, COUNT(*) as event_count')
            ->groupBy('heartbeat_monitor_id')
            ->pluck('event_count', 'heartbeat_monitor_id');

        $hbIncidents = Incident::query()
            ->whereIn('heartbeat_monitor_id', $hbIds)
            ->where('started_at', '<=', $range->endUtc)
            ->where(function (Builder $query) use ($range): void {
                $query
                    ->whereNull('resolved_at')
                    ->orWhere('resolved_at', '>=', $range->startUtc);
            })
            ->get();

        $incidentsByHb = $hbIncidents->groupBy('heartbeat_monitor_id');
        $elapsedSeconds = max(1, $range->elapsedWindowSeconds());

        $totalEvents = 0;
        $totalDowntimeSeconds = 0;
        $monitorsWithData = 0;
        $availabilitySum = 0.0;
        $rows = [];

        foreach ($heartbeats as $hb) {
            $events = (int) ($eventCounts[$hb->id] ?? 0);
            $totalEvents += $events;
            /** @var Collection<int, Incident> $hbIncs */
            $hbIncs = $incidentsByHb->get($hb->id, collect());
            $downtimeSeconds = $this->mergedDowntimeSeconds($hbIncs, $range);
            $totalDowntimeSeconds += $downtimeSeconds;

            $hasData = $events > 0 || $hbIncs->isNotEmpty();
            $availability = null;
            if ($hasData) {
                $uptimeRatio = max(0.0, min(1.0, ($elapsedSeconds - $downtimeSeconds) / $elapsedSeconds));
                $availability = round($uptimeRatio * 100, 3);
                $availabilitySum += $availability;
                $monitorsWithData++;
            }

            $rows[] = [
                'id' => $hb->id,
                'name' => $hb->name,
                'is_active' => $hb->is_active,
                'current_status' => $hb->current_status,
                'expected_interval_minutes' => $hb->expected_interval_minutes,
                'grace_period_minutes' => $hb->grace_period_minutes,
                'events_received' => $events,
                'incident_count' => $hbIncs->count(),
                'downtime_seconds' => $downtimeSeconds,
                'availability_percent' => $availability,
                'last_heartbeat_at' => $hb->last_heartbeat_at?->utc()->toISOString(),
            ];
        }

        return [
            'total_monitors' => $heartbeats->count(),
            'active_monitors' => $heartbeats->where('is_active', true)->count(),
            'healthy_monitors' => $heartbeats->where('is_active', true)->where('current_status', HeartbeatMonitor::STATUS_UP)->count(),
            'down_monitors' => $heartbeats->where('is_active', true)->where('current_status', HeartbeatMonitor::STATUS_DOWN)->count(),
            'paused_monitors' => $heartbeats->where('is_active', false)->count(),
            'events_received' => $totalEvents,
            'total_incidents' => $hbIncidents->count(),
            'open_incidents' => $hbIncidents->where('status', Incident::STATUS_OPEN)->count(),
            'resolved_incidents' => $hbIncidents->where('status', Incident::STATUS_RESOLVED)->count(),
            'total_downtime_seconds' => $totalDowntimeSeconds,
            'availability_percent' => $monitorsWithData > 0
                ? round($availabilitySum / $monitorsWithData, 3)
                : null,
            'monitors' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMeta(ReportDateRange $range, ?Monitor $monitor): array
    {
        return [
            'generated_at' => now()->toISOString(),
            'range' => $range->toArray(),
            'scope' => $monitor === null ? 'all_monitors' : 'single_monitor',
            'monitor' => $monitor !== null ? [
                'id' => $monitor->id,
                'name' => $monitor->name,
                'url' => $monitor->url,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyResponseTimeAnalytics(): array
    {
        return [
            'sample_count' => 0,
            'average_ms' => null,
            'min_ms' => null,
            'max_ms' => null,
            'median_ms' => null,
            'p95_ms' => null,
            'p99_ms' => null,
            'p95_min_samples' => max(1, (int) config('reports.p95_min_samples', 5)),
            'p99_min_samples' => max(1, (int) config('reports.p99_min_samples', 20)),
            'comparison' => [
                'previous_average_ms' => null,
                'delta_ms' => null,
                'delta_percent' => null,
                'direction' => 'no_data',
            ],
            'slowest_monitors' => [],
        ];
    }

    /**
     * @template T
     *
     * @param  array<int, T>  $items
     * @return array{data: array<int, T>, meta: array<string, int|null>}
     */
    private function paginateArray(array $items, int $page, int $perPage): array
    {
        $total = count($items);
        $safePerPage = max(1, min(100, $perPage));
        $lastPage = max(1, (int) ceil($total / $safePerPage));
        $safePage = max(1, min($lastPage, $page));
        $offset = ($safePage - 1) * $safePerPage;
        $slice = array_slice($items, $offset, $safePerPage);

        return [
            'data' => array_values($slice),
            'meta' => [
                'current_page' => $safePage,
                'last_page' => $lastPage,
                'per_page' => $safePerPage,
                'total' => $total,
                'from' => $total > 0 ? $offset + 1 : null,
                'to' => $total > 0 ? $offset + count($slice) : null,
            ],
        ];
    }

    /**
     * Caches expensive aggregate report responses safely, skipping cache when live open incidents exist.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function rememberSafe(
        string $section,
        ReportDateRange $range,
        ?Monitor $monitor,
        ?float $slaTargetOverride,
        callable $callback,
    ): mixed {
        $ttl = (int) config('reports.cache_ttl_seconds', 60);
        if ($ttl <= 0) {
            return $callback();
        }

        // Never cache when an open incident exists in scope (ongoing duration changes every second)
        $openIncidentQuery = Incident::query()->where('status', Incident::STATUS_OPEN);
        if ($monitor !== null) {
            $openIncidentQuery->where('monitor_id', $monitor->id);
        }
        if ($openIncidentQuery->exists()) {
            return $callback();
        }

        $version = ReportCacheVersion::current();
        $fingerprint = md5(json_encode([
            $section,
            $range->preset,
            $range->startUtc->format('Y-m-d H:i'),
            $range->endUtc->format('Y-m-d H:i'),
            $range->displayTimezone,
            $monitor?->id,
            $slaTargetOverride,
        ]));

        $cacheKey = "uptimewatch:reports:v{$version}:{$section}:{$fingerprint}";

        return Cache::remember($cacheKey, now()->addSeconds($ttl), $callback);
    }

    /**
     * Real Stage 12 Advanced Monitoring analytics summary for Reports & Exports.
     *
     * @return array<string, mixed>
     */
    private function buildAdvancedMonitoringAnalytics(ReportDateRange $range): array
    {
        $sslMonitors = SslMonitor::query()->get();
        $domainMonitors = DomainMonitor::query()->get();
        $dnsMonitors = DnsMonitor::query()->get();
        $contentMonitors = ContentMonitor::query()->get();

        $incidentsInRange = AdvancedMonitoringIncident::query()
            ->where('started_at', '<=', $range->endUtc)
            ->where(static function ($q) use ($range): void {
                $q->whereNull('resolved_at')->orWhere('resolved_at', '>=', $range->startUtc);
            })
            ->get();

        return [
            'ssl' => [
                'total' => $sslMonitors->count(),
                'valid' => $sslMonitors->where('current_status', SslMonitor::STATUS_VALID)->count(),
                'expiring_soon' => $sslMonitors->where('current_status', SslMonitor::STATUS_EXPIRING_SOON)->count(),
                'expired' => $sslMonitors->where('current_status', SslMonitor::STATUS_EXPIRED)->count(),
                'errors' => $sslMonitors->whereIn('current_status', [SslMonitor::STATUS_INVALID, SslMonitor::STATUS_ERROR])->count(),
            ],
            'domains' => [
                'total' => $domainMonitors->count(),
                'active' => $domainMonitors->where('current_status', DomainMonitor::STATUS_ACTIVE)->count(),
                'expiring_soon' => $domainMonitors->where('current_status', DomainMonitor::STATUS_EXPIRING_SOON)->count(),
                'expired' => $domainMonitors->where('current_status', DomainMonitor::STATUS_EXPIRED)->count(),
                'unknown' => $domainMonitors->whereIn('current_status', [DomainMonitor::STATUS_UNKNOWN, DomainMonitor::STATUS_ERROR])->count(),
            ],
            'dns' => [
                'total' => $dnsMonitors->count(),
                'matched' => $dnsMonitors->where('current_status', DnsMonitor::STATUS_MATCHED)->count(),
                'changes_detected' => $dnsMonitors->whereIn('current_status', [DnsMonitor::STATUS_CHANGED, DnsMonitor::STATUS_MISSING, DnsMonitor::STATUS_ERROR])->count(),
            ],
            'content' => [
                'total' => $contentMonitors->count(),
                'matched' => $contentMonitors->where('current_status', ContentMonitor::STATUS_MATCHED)->count(),
                'failures' => $contentMonitors->whereIn('current_status', [ContentMonitor::STATUS_FAILED, ContentMonitor::STATUS_CHANGED, ContentMonitor::STATUS_ERROR])->count(),
            ],
            'slow_websites' => Monitor::query()->where('is_active', true)->where('is_performance_degraded', true)->count(),
            'incidents_in_range' => $incidentsInRange->count(),
            'open_incidents' => $incidentsInRange->where('status', AdvancedMonitoringIncident::STATUS_OPEN)->count(),
        ];
    }
}
