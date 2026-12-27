<?php

namespace App\Services\Heartbeats;

use App\Models\HeartbeatMonitor;
use App\Models\Incident;
use App\Services\Notifications\NotificationDispatcherService;
use App\Services\Notifications\SecretRedactor;
use App\Services\Reports\ReportCacheVersion;
use App\Services\StatusPages\StatusPageCacheVersion;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class HeartbeatEvaluationService
{
    public function __construct(
        private readonly NotificationDispatcherService $notifications,
    ) {}

    /**
     * Scan active heartbeat monitors whose next_expected_at has elapsed and detect overdue monitors.
     * Uses chunked queries to avoid loading all monitors into PHP memory at once.
     */
    public function evaluateOverdueHeartbeats(?CarbonInterface $now = null): int
    {
        $evaluatedAt = $now !== null
            ? CarbonImmutable::instance($now)->utc()
            : CarbonImmutable::now('UTC');

        $openedIncidents = 0;

        HeartbeatMonitor::query()
            ->where('is_active', true)
            ->whereNotNull('next_expected_at')
            ->where('next_expected_at', '<=', $evaluatedAt)
            ->select(['id'])
            ->chunkById(100, function ($candidates) use ($evaluatedAt, &$openedIncidents): void {
                foreach ($candidates as $candidate) {
                    try {
                        $opened = $this->evaluateSingleMonitor((int) $candidate->id, $evaluatedAt);
                        if ($opened) {
                            $openedIncidents++;
                        }
                    } catch (Throwable $exception) {
                        Log::error('Failed to evaluate heartbeat monitor.', [
                            'heartbeat_monitor_id' => $candidate->id,
                            'error' => SecretRedactor::sanitize($exception->getMessage()),
                        ]);
                    }
                }
            });

        return $openedIncidents;
    }

    private function evaluateSingleMonitor(int $heartbeatMonitorId, CarbonImmutable $evaluatedAt): bool
    {
        /** @var array{created_incident: ?Incident, monitor: ?HeartbeatMonitor, state_changed: bool} $result */
        $result = DB::transaction(function () use ($heartbeatMonitorId, $evaluatedAt): array {
            /** @var ?HeartbeatMonitor $monitor */
            $monitor = HeartbeatMonitor::query()
                ->whereKey($heartbeatMonitorId)
                ->lockForUpdate()
                ->first();

            if ($monitor === null || ! $monitor->is_active || ! $monitor->isOverdueAt($evaluatedAt)) {
                return ['created_incident' => null, 'monitor' => null, 'state_changed' => false];
            }

            /** @var ?Incident $existingOpen */
            $existingOpen = Incident::query()
                ->where('heartbeat_monitor_id', $monitor->id)
                ->where('status', Incident::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            if ($existingOpen !== null) {
                $changed = false;
                if ($monitor->current_status !== HeartbeatMonitor::STATUS_DOWN) {
                    $monitor->update(['current_status' => HeartbeatMonitor::STATUS_DOWN]);
                    $changed = true;
                }

                return ['created_incident' => null, 'monitor' => $monitor, 'state_changed' => $changed];
            }

            $deadline = $monitor->deadlineAt()?->utc();
            $deadlineStr = $deadline ? $deadline->format('Y-m-d H:i:s').' UTC' : $evaluatedAt->format('Y-m-d H:i:s').' UTC';
            $description = sprintf(
                'Expected a heartbeat every %d minute%s (+%d minute%s grace). No heartbeat arrived before %s.',
                $monitor->expected_interval_minutes,
                $monitor->expected_interval_minutes === 1 ? '' : 's',
                $monitor->grace_period_minutes,
                $monitor->grace_period_minutes === 1 ? '' : 's',
                $deadlineStr,
            );

            $incident = Incident::query()->create([
                'monitor_id' => null,
                'heartbeat_monitor_id' => $monitor->id,
                'source_type' => Incident::SOURCE_HEARTBEAT,
                'title' => "{$monitor->name} missed expected heartbeat",
                'description' => $description,
                'status' => Incident::STATUS_OPEN,
                'started_at' => $evaluatedAt,
                'resolved_at' => null,
            ]);

            $monitor->update([
                'current_status' => HeartbeatMonitor::STATUS_DOWN,
                'last_incident_at' => $evaluatedAt,
            ]);

            return [
                'created_incident' => $incident,
                'monitor' => $monitor->fresh(),
                'state_changed' => true,
            ];
        });

        if ($result['state_changed']) {
            ReportCacheVersion::bump();
            StatusPageCacheVersion::bump();
        }

        $incident = $result['created_incident'];
        $monitor = $result['monitor'];

        if ($incident === null || $monitor === null) {
            return false;
        }

        try {
            $this->notifications->dispatchHeartbeatDown($monitor, $incident);
        } catch (Throwable $exception) {
            Log::warning('Failed to enqueue missed heartbeat notification.', [
                'heartbeat_monitor_id' => $monitor->id,
                'incident_id' => $incident->id,
                'error' => SecretRedactor::sanitize($exception->getMessage()),
            ]);
        }

        return true;
    }
}
