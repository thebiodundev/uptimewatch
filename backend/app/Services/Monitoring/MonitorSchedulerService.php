<?php

namespace App\Services\Monitoring;

use App\Jobs\CheckMonitorJob;
use App\Models\Monitor;
use App\Services\Notifications\SecretRedactor;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MonitorSchedulerService
{
    public function dispatchDueMonitors(?CarbonInterface $now = null): int
    {
        $timestamp = $now ?? now();
        $staleSeconds = max(30, (int) config('monitoring.stale_dispatch_seconds', 120));

        $dueMonitorIds = Monitor::query()
            ->dueForCheck($timestamp, $staleSeconds)
            ->orderBy('next_check_at')
            ->pluck('id');

        $dispatchedCount = 0;

        foreach ($dueMonitorIds as $monitorId) {
            $claimed = $this->claimMonitorForCheck((int) $monitorId, $timestamp, $staleSeconds);

            if (! $claimed) {
                continue;
            }

            try {
                CheckMonitorJob::dispatch((int) $monitorId)
                    ->onQueue((string) config('monitoring.queue', 'default'));

                $dispatchedCount++;
            } catch (\Throwable $exception) {
                Log::error('Failed to dispatch scheduled monitor check job.', [
                    'monitor_id' => $monitorId,
                    'exception' => $exception::class,
                    'message' => SecretRedactor::sanitize($exception->getMessage()),
                ]);

                Monitor::query()
                    ->whereKey($monitorId)
                    ->update(['check_dispatched_at' => null]);
            }
        }

        return $dispatchedCount;
    }

    private function claimMonitorForCheck(int $monitorId, CarbonInterface $now, int $staleSeconds): bool
    {
        return DB::transaction(function () use ($monitorId, $now, $staleSeconds): bool {
            $staleCutoff = $now->copy()->subSeconds($staleSeconds);

            $monitor = Monitor::query()
                ->whereKey($monitorId)
                ->lockForUpdate()
                ->first();

            if ($monitor === null || ! $monitor->is_active) {
                return false;
            }

            if ($monitor->next_check_at !== null && $monitor->next_check_at->greaterThan($now)) {
                return false;
            }

            if ($monitor->check_dispatched_at !== null && $monitor->check_dispatched_at->greaterThan($staleCutoff)) {
                return false;
            }

            $monitor->update([
                'check_dispatched_at' => $now,
            ]);

            return true;
        });
    }
}
