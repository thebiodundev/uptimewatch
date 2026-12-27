<?php

namespace App\Services\Monitoring;

use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Services\AdvancedMonitoring\PerformanceIntelligenceService;
use App\Services\Notifications\NotificationDispatcherService;
use App\Services\Notifications\SecretRedactor;
use App\Services\Reports\ReportCacheVersion;
use App\Services\StatusPages\StatusPageCacheVersion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MonitorCheckService
{
    public function __construct(
        private readonly MonitorUrlValidator $urlValidator,
        private readonly HttpProbeClient $httpProbeClient,
        private readonly NotificationDispatcherService $notificationDispatcher,
        private readonly PerformanceIntelligenceService $performanceIntelligence,
    ) {}

    public function execute(int $monitorId): ?MonitorCheck
    {
        $lock = Cache::lock("uptimewatch:monitor-check:{$monitorId}", 90);

        if (! $lock->get()) {
            return null;
        }

        try {
            $monitor = Monitor::query()->find($monitorId);

            if ($monitor === null) {
                return null;
            }

            if (! $monitor->is_active) {
                $monitor->update(['check_dispatched_at' => null]);

                return null;
            }

            $probeResult = $this->runSecureProbe($monitor);
            $checkedAt = now();

            $isUp = $probeResult->succeeded
                && $probeResult->httpStatusCode !== null
                && $monitor->matchesExpectedStatusCode($probeResult->httpStatusCode);

            $errorMessage = null;
            if (! $isUp) {
                $errorMessage = $probeResult->errorMessage;

                if ($errorMessage === null && $probeResult->httpStatusCode !== null) {
                    $errorMessage = "Unexpected HTTP status code {$probeResult->httpStatusCode}.";
                }

                $errorMessage = Str::limit($errorMessage ?? 'Website check failed.', 490, '…');
            }

            $failureThreshold = max(1, (int) config('monitoring.failure_threshold', 2));

            /** @var array{check: MonitorCheck, monitor: Monitor, opened_incident: ?Incident, resolved_incident: ?Incident}|null $outcome */
            $outcome = DB::transaction(function () use (
                $monitorId,
                $probeResult,
                $checkedAt,
                $isUp,
                $errorMessage,
                $failureThreshold,
            ): ?array {
                $lockedMonitor = Monitor::query()->lockForUpdate()->find($monitorId);

                if ($lockedMonitor === null || ! $lockedMonitor->is_active) {
                    return null;
                }

                $check = MonitorCheck::query()->create([
                    'monitor_id' => $lockedMonitor->id,
                    'status' => $isUp ? MonitorCheck::STATUS_UP : MonitorCheck::STATUS_DOWN,
                    'http_status_code' => $probeResult->httpStatusCode,
                    'response_time_ms' => $probeResult->responseTimeMs,
                    'error_message' => $errorMessage,
                    'checked_at' => $checkedAt,
                ]);

                $nextCheckAt = $checkedAt->copy()->addMinutes($lockedMonitor->check_interval);
                $openedIncident = null;
                $resolvedIncident = null;

                if ($isUp) {
                    $lockedMonitor->update([
                        'current_status' => Monitor::STATUS_UP,
                        'last_checked_at' => $checkedAt,
                        'next_check_at' => $nextCheckAt,
                        'check_dispatched_at' => null,
                        'consecutive_failures' => 0,
                        'last_response_time_ms' => $probeResult->responseTimeMs,
                        'last_http_status' => $probeResult->httpStatusCode,
                        'last_error' => null,
                    ]);

                    $openIncident = Incident::query()
                        ->where('monitor_id', $lockedMonitor->id)
                        ->where('status', Incident::STATUS_OPEN)
                        ->lockForUpdate()
                        ->first();

                    if ($openIncident !== null) {
                        $openIncident->update([
                            'status' => Incident::STATUS_RESOLVED,
                            'resolved_at' => $checkedAt,
                        ]);
                        $resolvedIncident = $openIncident->fresh();
                    }
                } else {
                    $newConsecutiveFailures = $lockedMonitor->consecutive_failures + 1;
                    $markDown = $newConsecutiveFailures >= $failureThreshold;

                    $lockedMonitor->update([
                        'current_status' => $markDown ? Monitor::STATUS_DOWN : $lockedMonitor->current_status,
                        'last_checked_at' => $checkedAt,
                        'next_check_at' => $nextCheckAt,
                        'check_dispatched_at' => null,
                        'consecutive_failures' => $newConsecutiveFailures,
                        'last_response_time_ms' => $probeResult->responseTimeMs,
                        'last_http_status' => $probeResult->httpStatusCode,
                        'last_error' => $errorMessage,
                    ]);

                    if ($markDown) {
                        $existingOpenIncident = Incident::query()
                            ->where('monitor_id', $lockedMonitor->id)
                            ->where('status', Incident::STATUS_OPEN)
                            ->lockForUpdate()
                            ->first();

                        if ($existingOpenIncident === null) {
                            $openedIncident = Incident::query()->create([
                                'monitor_id' => $lockedMonitor->id,
                                'title' => "{$lockedMonitor->name} is down",
                                'description' => $errorMessage,
                                'status' => Incident::STATUS_OPEN,
                                'started_at' => $checkedAt,
                                'resolved_at' => null,
                            ]);
                        }
                    }
                }

                return [
                    'check' => $check,
                    'monitor' => $lockedMonitor->fresh(),
                    'opened_incident' => $openedIncident,
                    'resolved_incident' => $resolvedIncident,
                ];
            });

            if ($outcome === null) {
                return null;
            }

            ReportCacheVersion::bump();
            StatusPageCacheVersion::bump();

            // Dispatch notifications AFTER transaction commit, completely isolated from monitoring success
            $this->dispatchNotificationsSafely(
                $outcome['monitor'],
                $outcome['check'],
                $outcome['opened_incident'],
                $outcome['resolved_incident'],
            );

            // Evaluate response-time intelligence safely without affecting monitor check reliability
            try {
                $this->performanceIntelligence->evaluateCheckLatency($outcome['monitor'], $outcome['check']);
            } catch (\Throwable $perfException) {
                Log::warning('Performance intelligence evaluation failed without impacting check.', [
                    'monitor_id' => $outcome['monitor']->id,
                    'message' => SecretRedactor::sanitize($perfException->getMessage()),
                ]);
            }

            return $outcome['check'];
        } catch (\Throwable $exception) {
            Log::error('Unexpected failure while executing monitor check.', [
                'monitor_id' => $monitorId,
                'exception' => $exception::class,
                'message' => SecretRedactor::sanitize($exception->getMessage()),
            ]);

            Monitor::query()
                ->whereKey($monitorId)
                ->update(['check_dispatched_at' => null]);

            throw $exception;
        } finally {
            $lock->release();
        }
    }

    private function dispatchNotificationsSafely(
        Monitor $monitor,
        MonitorCheck $check,
        ?Incident $openedIncident,
        ?Incident $resolvedIncident,
    ): void {
        try {
            if ($openedIncident !== null) {
                $this->notificationDispatcher->dispatchMonitorDown($monitor, $openedIncident, $check);
            }

            if ($resolvedIncident !== null) {
                $this->notificationDispatcher->dispatchMonitorRecovered($monitor, $resolvedIncident);
            }
        } catch (\Throwable $exception) {
            Log::error('Notification dispatch failed without impacting monitoring check.', [
                'monitor_id' => $monitor->id,
                'exception' => $exception::class,
                'message' => SecretRedactor::sanitize($exception->getMessage()),
            ]);
        }
    }

    private function runSecureProbe(Monitor $monitor): HttpProbeResult
    {
        try {
            $validatedEndpoint = $this->urlValidator->resolveAndValidate($monitor->url);
        } catch (UnsafeMonitorTargetException $exception) {
            return HttpProbeResult::failed($exception->getMessage());
        }

        return $this->httpProbeClient->probe($validatedEndpoint, $monitor->timeout);
    }
}
