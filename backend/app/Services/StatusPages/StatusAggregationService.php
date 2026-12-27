<?php

namespace App\Services\StatusPages;

use App\Models\HeartbeatMonitor;
use App\Models\Monitor;

class StatusAggregationService
{
    public const STATUS_OPERATIONAL = 'operational';

    public const STATUS_DEGRADED = 'degraded_performance';

    public const STATUS_PARTIAL_OUTAGE = 'partial_outage';

    public const STATUS_MAJOR_OUTAGE = 'major_outage';

    public const STATUS_MAINTENANCE = 'maintenance';

    public const STATUS_PAUSED = 'paused';

    public const STATUS_NO_DATA = 'no_data';

    /**
     * Evaluate a single assigned service's public status deterministically from real monitor data.
     *
     * Rules:
     * 1. Active public maintenance covering this service -> Maintenance
     * 2. Paused monitor (is_active === false) -> Paused (never treated as failed)
     * 3. No check history / unknown status -> No Data (never treated as Operational)
     * 4. Down monitor -> Major Outage
     * 5. Up monitor with response time exceeding degraded threshold -> Degraded Performance
     * 6. Up monitor within threshold -> Operational
     *
     * @return array{status: string, label: string}
     */
    public function evaluateService(
        Monitor $monitor,
        bool $underMaintenance = false,
        ?int $degradedThresholdMs = null,
    ): array {
        if ($underMaintenance) {
            return [
                'status' => self::STATUS_MAINTENANCE,
                'label' => 'Maintenance',
            ];
        }

        if (! $monitor->is_active) {
            return [
                'status' => self::STATUS_PAUSED,
                'label' => 'Monitoring Paused',
            ];
        }

        if ($monitor->last_checked_at === null || ($monitor->current_status ?? Monitor::STATUS_UNKNOWN) === Monitor::STATUS_UNKNOWN) {
            return [
                'status' => self::STATUS_NO_DATA,
                'label' => 'No Data Yet',
            ];
        }

        if ($monitor->current_status === Monitor::STATUS_DOWN) {
            return [
                'status' => self::STATUS_MAJOR_OUTAGE,
                'label' => 'Major Outage',
            ];
        }

        $threshold = $degradedThresholdMs ?? max(100, (int) config('status_pages.degraded_response_time_ms', 2000));
        if ($monitor->last_response_time_ms !== null && $monitor->last_response_time_ms > $threshold) {
            return [
                'status' => self::STATUS_DEGRADED,
                'label' => 'Degraded Performance',
            ];
        }

        return [
            'status' => self::STATUS_OPERATIONAL,
            'label' => 'Operational',
        ];
    }

    /**
     * Evaluate an external heartbeat monitor assigned to a public status page.
     *
     * Rules:
     * 1. Active public maintenance -> Maintenance
     * 2. Paused heartbeat monitor -> Paused
     * 3. Never received a heartbeat yet (pending / null last_heartbeat_at) -> No Data Yet
     * 4. Missed heartbeat (down) -> Major Outage
     * 5. Receiving heartbeats on schedule (up) -> Operational
     *
     * @return array{status: string, label: string}
     */
    public function evaluateHeartbeatService(
        HeartbeatMonitor $heartbeat,
        bool $underMaintenance = false,
    ): array {
        if ($underMaintenance) {
            return [
                'status' => self::STATUS_MAINTENANCE,
                'label' => 'Maintenance',
            ];
        }

        if (! $heartbeat->is_active) {
            return [
                'status' => self::STATUS_PAUSED,
                'label' => 'Monitoring Paused',
            ];
        }

        if ($heartbeat->last_heartbeat_at === null || $heartbeat->current_status === HeartbeatMonitor::STATUS_PENDING) {
            return [
                'status' => self::STATUS_NO_DATA,
                'label' => 'No Data Yet',
            ];
        }

        if ($heartbeat->current_status === HeartbeatMonitor::STATUS_DOWN) {
            return [
                'status' => self::STATUS_MAJOR_OUTAGE,
                'label' => 'Major Outage',
            ];
        }

        return [
            'status' => self::STATUS_OPERATIONAL,
            'label' => 'Operational',
        ];
    }

    /**
     * Aggregate overall public status page status across all enabled visible services.
     *
     * Rules:
     * - Paused services are excluded from active failure denominators.
     * - If active maintenance is in progress and no services are failing -> Maintenance.
     * - If there are no active evaluated services or all have no_data -> No Data.
     * - If all evaluated active services are failing -> Major Outage.
     * - If a subset of evaluated active services are failing -> Partial Outage.
     * - If any service is in maintenance -> Maintenance.
     * - If any service has degraded performance -> Degraded Performance.
     * - Otherwise all evaluated services are healthy -> Operational.
     *
     * @param  array<int, string>  $serviceStatuses
     * @return array{status: string, label: string, summary: string}
     */
    public function aggregateOverall(
        array $serviceStatuses,
        bool $hasActivePageMaintenance = false,
    ): array {
        $activeStatuses = array_values(array_filter(
            $serviceStatuses,
            static fn (string $status): bool => $status !== self::STATUS_PAUSED,
        ));

        $evaluatedStatuses = array_values(array_filter(
            $activeStatuses,
            static fn (string $status): bool => $status !== self::STATUS_NO_DATA,
        ));

        $failingCount = count(array_filter(
            $evaluatedStatuses,
            static fn (string $status): bool => $status === self::STATUS_MAJOR_OUTAGE,
        ));

        $degradedCount = count(array_filter(
            $evaluatedStatuses,
            static fn (string $status): bool => $status === self::STATUS_DEGRADED,
        ));

        $maintenanceCount = count(array_filter(
            $evaluatedStatuses,
            static fn (string $status): bool => $status === self::STATUS_MAINTENANCE,
        ));

        if ($failingCount > 0) {
            if ($failingCount === count($evaluatedStatuses)) {
                return [
                    'status' => self::STATUS_MAJOR_OUTAGE,
                    'label' => 'Major Outage',
                    'summary' => 'All monitored services are currently experiencing an outage.',
                ];
            }

            return [
                'status' => self::STATUS_PARTIAL_OUTAGE,
                'label' => 'Partial Outage',
                'summary' => 'Some monitored services are currently experiencing disruptions.',
            ];
        }

        if ($hasActivePageMaintenance || $maintenanceCount > 0) {
            return [
                'status' => self::STATUS_MAINTENANCE,
                'label' => 'Under Maintenance',
                'summary' => 'Scheduled maintenance is currently in progress.',
            ];
        }

        if ($evaluatedStatuses === []) {
            return [
                'status' => self::STATUS_NO_DATA,
                'label' => 'Monitoring Data Unavailable',
                'summary' => 'Monitoring check data is not yet available for these services.',
            ];
        }

        if ($degradedCount > 0) {
            return [
                'status' => self::STATUS_DEGRADED,
                'label' => 'Degraded Performance',
                'summary' => 'Some services are experiencing slower than normal response times.',
            ];
        }

        return [
            'status' => self::STATUS_OPERATIONAL,
            'label' => 'All Systems Operational',
            'summary' => 'All monitored services are operating normally.',
        ];
    }
}
