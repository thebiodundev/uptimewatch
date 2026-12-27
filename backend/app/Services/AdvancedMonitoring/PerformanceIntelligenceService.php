<?php

namespace App\Services\AdvancedMonitoring;

use App\Models\AdvancedMonitoringIncident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PerformanceIntelligenceService
{
    public const DEFAULT_LATENCY_THRESHOLD_MS = 2000;

    public const DEFAULT_CONSECUTIVE_SLOW_THRESHOLD = 3;

    public const SPIKE_MULTIPLIER = 2.5;

    public function __construct(
        private readonly MaintenanceSuppressionService $maintenance,
        private readonly AdvancedAlertDispatcherService $alerts,
    ) {}

    /**
     * Evaluate a newly recorded website check for sustained latency degradation or sudden spike.
     * Called after MonitorCheckService commits — must never interrupt uptime checking.
     */
    public function evaluateCheckLatency(Monitor $monitor, MonitorCheck $check): void
    {
        if ($check->status !== MonitorCheck::STATUS_UP || $check->response_time_ms === null) {
            return;
        }

        $thresholdMs = max(100, (int) ($monitor->latency_threshold_ms ?? self::DEFAULT_LATENCY_THRESHOLD_MS));
        $requiredConsecutive = max(1, (int) ($monitor->latency_consecutive_threshold ?? self::DEFAULT_CONSECUTIVE_SLOW_THRESHOLD));
        $latencyMs = (int) $check->response_time_ms;
        $checkedAt = $check->checked_at?->copy()->utc() ?? now()->utc();
        $suppressed = $this->maintenance->isUnderActiveMaintenance($monitor->id, $checkedAt);

        if ($latencyMs >= $thresholdMs) {
            $newConsecutive = ((int) $monitor->consecutive_slow_checks) + 1;
            $sustained = $newConsecutive >= $requiredConsecutive;

            $monitor->update([
                'consecutive_slow_checks' => $newConsecutive,
                'is_performance_degraded' => $sustained,
                'performance_alerted_at' => $sustained ? ($monitor->performance_alerted_at ?? $checkedAt) : $monitor->performance_alerted_at,
            ]);

            if ($sustained) {
                $incident = $this->alerts->openOrUpdateIncident(
                    category: AdvancedMonitoringIncident::CATEGORY_PERFORMANCE,
                    subjectType: 'monitor',
                    subjectId: $monitor->id,
                    subjectName: $monitor->name,
                    severity: AdvancedMonitoringIncident::SEVERITY_WARNING,
                    title: "Sustained slow response on {$monitor->name} ({$latencyMs} ms)",
                    description: "{$monitor->name} exceeded its {$thresholdMs} ms threshold for {$newConsecutive} consecutive checks (latest: {$latencyMs} ms).",
                    suppressedByMaintenance: $suppressed,
                );

                $this->alerts->dispatchAlert(
                    policy: AdvancedAlertDispatcherService::POLICY_SLOW_RESPONSE,
                    title: "Slow Response Degradation: {$monitor->name}",
                    summary: "{$monitor->name} responded in {$latencyMs} ms (threshold: {$thresholdMs} ms) for {$newConsecutive} consecutive checks.",
                    dedupeKey: "perf:{$monitor->id}:slow:inc:{$incident->id}",
                    suppressedByMaintenance: $suppressed,
                );
            }

            return;
        }

        $wasDegraded = (bool) $monitor->is_performance_degraded;

        if ($monitor->consecutive_slow_checks > 0 || $wasDegraded) {
            $monitor->update([
                'consecutive_slow_checks' => 0,
                'is_performance_degraded' => false,
                'performance_alerted_at' => null,
            ]);
        }

        if ($wasDegraded) {
            $resolved = $this->alerts->resolveOpenIncident(
                AdvancedMonitoringIncident::CATEGORY_PERFORMANCE,
                'monitor',
                $monitor->id,
            );

            if ($resolved !== null) {
                $this->alerts->dispatchAlert(
                    policy: AdvancedAlertDispatcherService::POLICY_SLOW_RESPONSE,
                    title: "Response Time Recovered: {$monitor->name}",
                    summary: "{$monitor->name} response time returned to normal ({$latencyMs} ms, below {$thresholdMs} ms threshold).",
                    dedupeKey: "perf:{$monitor->id}:recovered:{$resolved->id}",
                    isRecovery: true,
                    suppressedByMaintenance: $suppressed,
                );
            }
        }
    }

    /**
     * Build complete performance intelligence analytics for a date range and optional monitor filter.
     *
     * @return array<string, mixed>
     */
    public function analyze(string $range = '24h', ?int $monitorId = null): array
    {
        $now = now()->utc();
        [$from, $bucketSeconds] = match ($range) {
            '7d' => [$now->copy()->subDays(7), 21600],   // 6-hour buckets
            '30d' => [$now->copy()->subDays(30), 86400], // daily buckets
            default => [$now->copy()->subHours(24), 3600], // hourly buckets
        };

        $durationSeconds = max(1, (int) $from->diffInSeconds($now));
        $previousFrom = $from->copy()->subSeconds($durationSeconds);

        $baseQuery = MonitorCheck::query()
            ->whereNotNull('response_time_ms')
            ->where('checked_at', '>=', $from)
            ->where('checked_at', '<=', $now);

        if ($monitorId !== null) {
            $baseQuery->where('monitor_id', $monitorId);
        }

        $currentValues = (clone $baseQuery)
            ->orderBy('response_time_ms')
            ->limit(25000)
            ->pluck('response_time_ms')
            ->map(static fn ($v): int => (int) $v)
            ->all();

        $previousQuery = MonitorCheck::query()
            ->whereNotNull('response_time_ms')
            ->where('checked_at', '>=', $previousFrom)
            ->where('checked_at', '<', $from);

        if ($monitorId !== null) {
            $previousQuery->where('monitor_id', $monitorId);
        }

        $previousAvg = $previousQuery->avg('response_time_ms');
        $previousAvgMs = $previousAvg !== null ? round((float) $previousAvg, 1) : null;

        $stats = $this->computePercentiles($currentValues);
        $deltaMs = ($stats['avg_ms'] !== null && $previousAvgMs !== null)
            ? round($stats['avg_ms'] - $previousAvgMs, 1)
            : null;
        $deltaPercent = ($deltaMs !== null && $previousAvgMs !== null && $previousAvgMs > 0)
            ? round(($deltaMs / $previousAvgMs) * 100, 1)
            : null;

        // Time-series buckets from real checks only (never invent data for empty periods)
        $rawPoints = (clone $baseQuery)
            ->select(['checked_at', 'response_time_ms'])
            ->orderBy('checked_at')
            ->limit(25000)
            ->get();

        $buckets = [];
        foreach ($rawPoints as $point) {
            $ts = $point->checked_at instanceof Carbon ? $point->checked_at->timestamp : strtotime((string) $point->checked_at);
            $bucketStart = (int) (floor($ts / $bucketSeconds) * $bucketSeconds);
            $buckets[$bucketStart][] = (int) $point->response_time_ms;
        }
        ksort($buckets);

        $series = [];
        foreach ($buckets as $bucketTs => $values) {
            sort($values, SORT_NUMERIC);
            $bucketStats = $this->computePercentiles($values);
            $series[] = [
                'timestamp' => Carbon::createFromTimestampUTC($bucketTs)->toIso8601String(),
                'label' => $range === '30d'
                    ? Carbon::createFromTimestampUTC($bucketTs)->format('M j')
                    : Carbon::createFromTimestampUTC($bucketTs)->format('M j, H:i'),
                'avg_ms' => $bucketStats['avg_ms'],
                'p50_ms' => $bucketStats['p50_ms'],
                'p95_ms' => $bucketStats['p95_ms'],
                'p99_ms' => $bucketStats['p99_ms'],
                'min_ms' => $bucketStats['min_ms'],
                'max_ms' => $bucketStats['max_ms'],
                'samples' => $bucketStats['samples'],
            ];
        }

        // Per-monitor intelligence (slow monitors, spike detection, sustained degradation)
        $monitorsQuery = Monitor::query()->orderBy('name');
        if ($monitorId !== null) {
            $monitorsQuery->whereKey($monitorId);
        }
        $monitors = $monitorsQuery->get();

        $perMonitorCurrent = MonitorCheck::query()
            ->select([
                'monitor_id',
                DB::raw('COUNT(*) as sample_count'),
                DB::raw('AVG(response_time_ms) as avg_ms'),
                DB::raw('MIN(response_time_ms) as min_ms'),
                DB::raw('MAX(response_time_ms) as max_ms'),
            ])
            ->whereNotNull('response_time_ms')
            ->where('checked_at', '>=', $from)
            ->where('checked_at', '<=', $now)
            ->when($monitorId !== null, fn ($q) => $q->where('monitor_id', $monitorId))
            ->groupBy('monitor_id')
            ->get()
            ->keyBy('monitor_id');

        $perMonitorPrevious = MonitorCheck::query()
            ->select([
                'monitor_id',
                DB::raw('AVG(response_time_ms) as avg_ms'),
            ])
            ->whereNotNull('response_time_ms')
            ->where('checked_at', '>=', $previousFrom)
            ->where('checked_at', '<', $from)
            ->when($monitorId !== null, fn ($q) => $q->where('monitor_id', $monitorId))
            ->groupBy('monitor_id')
            ->get()
            ->keyBy('monitor_id');

        $monitorBreakdown = [];
        $slowCount = 0;
        $spikeCount = 0;

        foreach ($monitors as $m) {
            $curr = $perMonitorCurrent->get($m->id);
            $prev = $perMonitorPrevious->get($m->id);

            $mSamples = $curr ? (int) $curr->sample_count : 0;
            $mAvg = $curr && $curr->avg_ms !== null ? round((float) $curr->avg_ms, 1) : null;
            $mPrevAvg = $prev && $prev->avg_ms !== null ? round((float) $prev->avg_ms, 1) : null;

            $mValues = $mSamples > 0
                ? MonitorCheck::query()
                    ->where('monitor_id', $m->id)
                    ->whereNotNull('response_time_ms')
                    ->where('checked_at', '>=', $from)
                    ->where('checked_at', '<=', $now)
                    ->orderBy('response_time_ms')
                    ->limit(5000)
                    ->pluck('response_time_ms')
                    ->map(static fn ($v): int => (int) $v)
                    ->all()
                : [];
            $mPercentiles = $this->computePercentiles($mValues);

            $thresholdMs = max(100, (int) ($m->latency_threshold_ms ?? self::DEFAULT_LATENCY_THRESHOLD_MS));
            $isSlow = (bool) $m->is_performance_degraded
                || ($mAvg !== null && $mAvg >= $thresholdMs);

            // Detect sudden spike: latest latency >= 2.5x baseline average and >= 500ms
            $latestMs = $m->last_response_time_ms;
            $baselineForSpike = $mPrevAvg ?? $mAvg;
            $isSpike = $latestMs !== null
                && $baselineForSpike !== null
                && $baselineForSpike > 0
                && $latestMs >= max(500, $baselineForSpike * self::SPIKE_MULTIPLIER);

            if ($isSlow) {
                $slowCount++;
            }
            if ($isSpike) {
                $spikeCount++;
            }

            $mDeltaPct = ($mAvg !== null && $mPrevAvg !== null && $mPrevAvg > 0)
                ? round((($mAvg - $mPrevAvg) / $mPrevAvg) * 100, 1)
                : null;

            $monitorBreakdown[] = [
                'monitor_id' => $m->id,
                'name' => $m->name,
                'url' => $m->url,
                'is_active' => (bool) $m->is_active,
                'current_status' => $m->current_status,
                'latency_threshold_ms' => $thresholdMs,
                'latency_consecutive_threshold' => max(1, (int) ($m->latency_consecutive_threshold ?? self::DEFAULT_CONSECUTIVE_SLOW_THRESHOLD)),
                'consecutive_slow_checks' => (int) $m->consecutive_slow_checks,
                'is_performance_degraded' => (bool) $m->is_performance_degraded,
                'is_slow' => $isSlow,
                'has_spike' => $isSpike,
                'last_response_time_ms' => $latestMs,
                'samples' => $mSamples,
                'avg_ms' => $mAvg,
                'min_ms' => $curr && $curr->min_ms !== null ? (int) $curr->min_ms : null,
                'max_ms' => $curr && $curr->max_ms !== null ? (int) $curr->max_ms : null,
                'p50_ms' => $mPercentiles['p50_ms'],
                'p95_ms' => $mPercentiles['p95_ms'],
                'p99_ms' => $mPercentiles['p99_ms'],
                'previous_avg_ms' => $mPrevAvg,
                'delta_percent' => $mDeltaPct,
            ];
        }

        usort($monitorBreakdown, static function (array $a, array $b): int {
            return ($b['avg_ms'] ?? -1) <=> ($a['avg_ms'] ?? -1);
        });

        return [
            'range' => $range,
            'from' => $from->toIso8601String(),
            'to' => $now->toIso8601String(),
            'summary' => [
                'samples' => $stats['samples'],
                'avg_ms' => $stats['avg_ms'],
                'min_ms' => $stats['min_ms'],
                'max_ms' => $stats['max_ms'],
                'p50_ms' => $stats['p50_ms'],
                'p95_ms' => $stats['p95_ms'],
                'p99_ms' => $stats['p99_ms'],
                'previous_avg_ms' => $previousAvgMs,
                'delta_ms' => $deltaMs,
                'delta_percent' => $deltaPercent,
                'slow_monitors_count' => $slowCount,
                'spike_monitors_count' => $spikeCount,
            ],
            'series' => $series,
            'monitors' => $monitorBreakdown,
        ];
    }

    /**
     * @param  array<int, int>  $sortedValues
     * @return array{samples: int, avg_ms: ?float, min_ms: ?int, max_ms: ?int, p50_ms: ?int, p95_ms: ?int, p99_ms: ?int}
     */
    public function computePercentiles(array $sortedValues): array
    {
        $count = count($sortedValues);
        if ($count === 0) {
            return [
                'samples' => 0,
                'avg_ms' => null,
                'min_ms' => null,
                'max_ms' => null,
                'p50_ms' => null,
                'p95_ms' => null,
                'p99_ms' => null,
            ];
        }

        return [
            'samples' => $count,
            'avg_ms' => round(array_sum($sortedValues) / $count, 1),
            'min_ms' => $sortedValues[0],
            'max_ms' => $sortedValues[$count - 1],
            'p50_ms' => $this->percentile($sortedValues, 50),
            'p95_ms' => $count >= 2 ? $this->percentile($sortedValues, 95) : null,
            'p99_ms' => $count >= 5 ? $this->percentile($sortedValues, 99) : null,
        ];
    }

    /**
     * @param  array<int, int>  $sorted
     */
    private function percentile(array $sorted, float $percent): int
    {
        $count = count($sorted);
        $index = (int) ceil(($percent / 100) * $count) - 1;
        $clamped = max(0, min($count - 1, $index));

        return $sorted[$clamped];
    }
}
