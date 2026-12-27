<?php

namespace App\Services\AdvancedMonitoring;

use App\Models\MaintenanceWindow;
use Carbon\CarbonInterface;

class MaintenanceSuppressionService
{
    /**
     * Determine whether alerts should be suppressed due to an active MaintenanceWindow.
     * Preserves actual monitoring checks and history — only suppresses alert noise.
     */
    public function isUnderActiveMaintenance(?int $monitorId = null, ?CarbonInterface $at = null): bool
    {
        $now = ($at ?? now())->utc();

        $windows = MaintenanceWindow::query()
            ->where('status', '!=', MaintenanceWindow::STATUS_CANCELLED)
            ->where('status', '!=', MaintenanceWindow::STATUS_COMPLETED)
            ->where(static function ($q) use ($now): void {
                $q->where('status', MaintenanceWindow::STATUS_IN_PROGRESS)
                    ->orWhere(static function ($scheduled) use ($now): void {
                        $scheduled->where('scheduled_start_at', '<=', $now)
                            ->where('scheduled_end_at', '>=', $now);
                    });
            })
            ->with('services:id,monitor_id')
            ->get();

        foreach ($windows as $window) {
            if (! $window->isActiveAt($now)) {
                continue;
            }

            // Global maintenance window (no specific services selected) covers all monitors
            if ($window->services->isEmpty()) {
                return true;
            }

            if ($monitorId !== null && $window->services->contains('monitor_id', $monitorId)) {
                return true;
            }
        }

        return false;
    }
}
