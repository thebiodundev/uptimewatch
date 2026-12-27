<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardOverviewController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $range = (string) $request->query('range', '24h');
        if (! in_array($range, ['24h', '7d', '30d', '90d'], true)) {
            $range = '24h';
        }

        $since = match ($range) {
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            '90d' => now()->subDays(90),
            default => now()->subHours(24),
        };

        $monitors = Monitor::query()->latest('id')->get();
        $activeMonitors = $monitors->where('is_active', true);
        $activeMonitorIds = $activeMonitors->pluck('id');

        $operationalCount = $activeMonitors->where('current_status', Monitor::STATUS_UP)->count();
        $downCount = $activeMonitors->where('current_status', Monitor::STATUS_DOWN)->count();
        $unknownCount = $activeMonitors->where('current_status', Monitor::STATUS_UNKNOWN)->count();

        $rangeChecks = MonitorCheck::query()
            ->whereIn('monitor_id', $activeMonitorIds)
            ->where('checked_at', '>=', $since)
            ->orderBy('checked_at')
            ->get(['id', 'monitor_id', 'status', 'http_status_code', 'response_time_ms', 'error_message', 'checked_at']);

        $totalChecks = $rangeChecks->count();
        $successfulChecks = $rangeChecks->where('status', MonitorCheck::STATUS_UP)->count();
        $overallUptimePercent = $totalChecks > 0
            ? round(($successfulChecks / $totalChecks) * 100, 2)
            : null;

        // Group checks into chronological time buckets for Uptime & Response Time charts
        $bucketFormat = $range === '24h' ? 'Y-m-d H:00' : 'Y-m-d';
        $labelFormat = $range === '24h' ? 'H:00' : 'M j';

        $groupedByBucket = $rangeChecks->groupBy(
            static fn (MonitorCheck $check): string => $check->checked_at->format($bucketFormat),
        );

        $uptimeHistory = [];
        $responseTimeHistory = [];

        foreach ($groupedByBucket as $bucketKey => $checksInBucket) {
            $first = $checksInBucket->first();
            $bucketTotal = $checksInBucket->count();
            $bucketUp = $checksInBucket->where('status', MonitorCheck::STATUS_UP)->count();

            $uptimeHistory[] = [
                'timestamp' => $first->checked_at->toISOString(),
                'label' => $first->checked_at->format($labelFormat),
                'uptimePercent' => round(($bucketUp / $bucketTotal) * 100, 2),
            ];

            $latencyChecks = $checksInBucket->filter(
                static fn (MonitorCheck $check): bool => $check->response_time_ms !== null,
            );

            if ($latencyChecks->isNotEmpty()) {
                $responseTimeHistory[] = [
                    'timestamp' => $first->checked_at->toISOString(),
                    'label' => $first->checked_at->format($labelFormat),
                    'responseTimeMs' => (int) round((float) $latencyChecks->avg('response_time_ms')),
                ];
            }
        }

        // Per-monitor uptime across all non-deleted monitors for the selected range
        $allMonitorChecks = MonitorCheck::query()
            ->whereIn('monitor_id', $monitors->pluck('id'))
            ->where('checked_at', '>=', $since)
            ->get(['monitor_id', 'status']);

        $checksByMonitor = $allMonitorChecks->groupBy('monitor_id');

        $monitorRows = $monitors->take(50)->map(static function (Monitor $monitor) use ($checksByMonitor): array {
            $items = $checksByMonitor->get($monitor->id);
            $uptimePercent = null;

            if ($items !== null && $items->isNotEmpty()) {
                $upCount = $items->where('status', MonitorCheck::STATUS_UP)->count();
                $uptimePercent = round(($upCount / $items->count()) * 100, 2);
            }

            $status = ! $monitor->is_active
                ? 'paused'
                : match ($monitor->current_status) {
                    Monitor::STATUS_UP => 'operational',
                    Monitor::STATUS_DOWN => 'down',
                    default => 'pending',
                };

            return [
                'id' => $monitor->id,
                'name' => $monitor->name,
                'url' => $monitor->url,
                'isActive' => $monitor->is_active,
                'status' => $status,
                'responseTimeMs' => $monitor->last_response_time_ms,
                'lastCheckedAt' => $monitor->last_checked_at?->toISOString(),
                'lastHttpStatus' => $monitor->last_http_status,
                'uptimePercent' => $uptimePercent,
                'checkInProgress' => $monitor->isCheckInProgress(),
            ];
        })->values()->all();

        $recentIncidents = Incident::query()
            ->whereHas('monitor')
            ->with('monitor')
            ->latest('started_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(static fn (Incident $incident): array => [
                'id' => $incident->id,
                'monitorId' => $incident->monitor_id,
                'monitorName' => $incident->monitor?->name ?? 'Monitor',
                'status' => $incident->status === Incident::STATUS_OPEN ? 'ongoing' : 'resolved',
                'summary' => $incident->description ?? $incident->title,
                'startedAt' => $incident->started_at->toISOString(),
                'resolvedAt' => $incident->resolved_at?->toISOString(),
                'durationSeconds' => $incident->durationSeconds(),
            ])
            ->values()
            ->all();

        $latestChecks = MonitorCheck::query()
            ->whereHas('monitor')
            ->with('monitor')
            ->latest('checked_at')
            ->latest('id')
            ->limit(8)
            ->get();

        $recentActivity = [];

        foreach ($recentIncidents as $incident) {
            $recentActivity[] = [
                'id' => "incident-{$incident['id']}",
                'type' => 'incident',
                'title' => $incident['status'] === 'ongoing'
                    ? "Incident opened for {$incident['monitorName']}"
                    : "Incident resolved for {$incident['monitorName']}",
                'description' => $incident['summary'],
                'occurredAt' => $incident['resolvedAt'] ?? $incident['startedAt'],
            ];
        }

        foreach ($latestChecks as $check) {
            $monitorName = $check->monitor?->name ?? 'Monitor';
            $statusDetail = $check->status === MonitorCheck::STATUS_UP
                ? sprintf(
                    'HTTP %s · %s',
                    $check->http_status_code ?? '—',
                    $check->response_time_ms !== null ? "{$check->response_time_ms} ms" : 'no latency',
                )
                : ($check->error_message ?? 'Check failed');

            $recentActivity[] = [
                'id' => "check-{$check->id}",
                'type' => 'check',
                'title' => $check->status === MonitorCheck::STATUS_UP
                    ? "{$monitorName} check passed"
                    : "{$monitorName} check failed",
                'description' => $statusDetail,
                'occurredAt' => $check->checked_at->toISOString(),
            ];
        }

        $latestNotificationLogs = NotificationLog::query()
            ->with('monitor')
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get();

        foreach ($latestNotificationLogs as $log) {
            $channelLabel = $log->channel === NotificationLog::CHANNEL_TELEGRAM ? 'Telegram' : 'Email';
            $targetName = $log->monitor?->name ?? $log->recipient;
            $eventLabel = match ($log->event_type) {
                NotificationLog::EVENT_MONITOR_DOWN => 'outage alert',
                NotificationLog::EVENT_MONITOR_RECOVERED => 'recovery alert',
                default => 'test notification',
            };

            $recentActivity[] = [
                'id' => "notification-{$log->id}",
                'type' => 'notification',
                'title' => match ($log->status) {
                    NotificationLog::STATUS_SENT => "{$channelLabel} {$eventLabel} sent",
                    NotificationLog::STATUS_FAILED => "{$channelLabel} {$eventLabel} failed",
                    default => "{$channelLabel} {$eventLabel} queued",
                },
                'description' => $log->status === NotificationLog::STATUS_FAILED && $log->error_message
                    ? "{$targetName} · {$log->error_message}"
                    : "Recipient: {$log->recipient}",
                'occurredAt' => ($log->sent_at ?? $log->created_at)->toISOString(),
            ];
        }

        usort(
            $recentActivity,
            static fn (array $a, array $b): int => strcmp($b['occurredAt'], $a['occurredAt']),
        );

        $notificationSetting = NotificationSetting::current();
        $notificationSentCount = NotificationLog::query()
            ->where('status', NotificationLog::STATUS_SENT)
            ->where('created_at', '>=', $since)
            ->count();
        $notificationFailedCount = NotificationLog::query()
            ->where('status', NotificationLog::STATUS_FAILED)
            ->where('created_at', '>=', $since)
            ->count();
        $notificationPendingCount = NotificationLog::query()
            ->where('status', NotificationLog::STATUS_PENDING)
            ->count();

        return response()->json([
            'range' => $range,
            'summary' => [
                'totalMonitors' => $monitors->count(),
                'activeMonitors' => $activeMonitors->count(),
                'pausedMonitors' => $monitors->count() - $activeMonitors->count(),
                'operational' => $operationalCount,
                'down' => $downCount,
                'unknown' => $unknownCount,
                'overallUptimePercent' => $overallUptimePercent,
            ],
            'notifications' => [
                'emailEnabled' => $notificationSetting->email_enabled,
                'telegramEnabled' => $notificationSetting->telegram_enabled,
                'sentCount' => $notificationSentCount,
                'failedCount' => $notificationFailedCount,
                'pendingCount' => $notificationPendingCount,
            ],
            'uptimeHistory' => $uptimeHistory,
            'responseTimeHistory' => $responseTimeHistory,
            'monitors' => $monitorRows,
            'recentIncidents' => $recentIncidents,
            'recentActivity' => array_slice($recentActivity, 0, 8),
        ]);
    }
}
