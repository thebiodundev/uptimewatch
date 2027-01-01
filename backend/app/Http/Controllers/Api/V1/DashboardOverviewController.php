<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AdvancedMonitoringIncident;
use App\Models\ContentMonitor;
use App\Models\DnsMonitor;
use App\Models\DomainMonitor;
use App\Models\HeartbeatEvent;
use App\Models\HeartbeatMonitor;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use App\Models\SslMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
        $activeMonitorIds = $activeMonitors->pluck('id')->all();
        $allMonitorIds = $monitors->pluck('id')->all();

        $operationalCount = $activeMonitors->where('current_status', Monitor::STATUS_UP)->count();
        $downCount = $activeMonitors->where('current_status', Monitor::STATUS_DOWN)->count();
        $unknownCount = $activeMonitors->where('current_status', Monitor::STATUS_UNKNOWN)->count();

        // Single SQL bucketed aggregation for active monitors (avoids loading raw checks into PHP memory)
        $uptimeHistory = [];
        $responseTimeHistory = [];
        $totalChecks = 0;
        $successfulChecks = 0;

        if ($activeMonitorIds !== []) {
            $driver = DB::connection()->getDriverName();
            $bucketExpr = $this->sqlBucketExpression($driver, $range);
            $labelFormat = $range === '24h' ? 'H:00' : 'M j';

            $bucketRows = MonitorCheck::query()
                ->whereIn('monitor_id', $activeMonitorIds)
                ->where('checked_at', '>=', $since)
                ->selectRaw("{$bucketExpr} as bucket_key")
                ->selectRaw('COUNT(*) as total_checks')
                ->selectRaw("SUM(CASE WHEN status = 'up' THEN 1 ELSE 0 END) as successful_checks")
                ->selectRaw('AVG(response_time_ms) as avg_rt')
                ->selectRaw('COUNT(response_time_ms) as rt_samples')
                ->groupByRaw($bucketExpr)
                ->orderByRaw('bucket_key ASC')
                ->get();

            foreach ($bucketRows as $row) {
                $bucketTotal = (int) $row->total_checks;
                $bucketUp = (int) $row->successful_checks;
                $totalChecks += $bucketTotal;
                $successfulChecks += $bucketUp;

                $bucketTime = CarbonImmutable::parse((string) $row->bucket_key, 'UTC');

                $uptimeHistory[] = [
                    'timestamp' => $bucketTime->toISOString(),
                    'label' => $bucketTime->format($labelFormat),
                    'uptimePercent' => round(($bucketUp / max(1, $bucketTotal)) * 100, 2),
                ];

                if ((int) $row->rt_samples > 0 && $row->avg_rt !== null) {
                    $responseTimeHistory[] = [
                        'timestamp' => $bucketTime->toISOString(),
                        'label' => $bucketTime->format($labelFormat),
                        'responseTimeMs' => (int) round((float) $row->avg_rt),
                    ];
                }
            }
        }

        $overallUptimePercent = $totalChecks > 0
            ? round(($successfulChecks / $totalChecks) * 100, 2)
            : null;

        // Single SQL GROUP BY monitor_id for per-monitor uptime across displayed monitors
        $displayedMonitors = $monitors->take(50);
        $displayedIds = $displayedMonitors->pluck('id')->all();
        $perMonitorAgg = [];

        if ($displayedIds !== []) {
            $monitorStatsRows = MonitorCheck::query()
                ->whereIn('monitor_id', $displayedIds)
                ->where('checked_at', '>=', $since)
                ->selectRaw('monitor_id')
                ->selectRaw('COUNT(*) as total_checks')
                ->selectRaw("SUM(CASE WHEN status = 'up' THEN 1 ELSE 0 END) as successful_checks")
                ->groupBy('monitor_id')
                ->get();

            foreach ($monitorStatsRows as $statRow) {
                $perMonitorAgg[(int) $statRow->monitor_id] = [
                    'total' => (int) $statRow->total_checks,
                    'up' => (int) $statRow->successful_checks,
                ];
            }
        }

        $monitorRows = $displayedMonitors->map(static function (Monitor $monitor) use ($perMonitorAgg): array {
            $stat = $perMonitorAgg[$monitor->id] ?? null;
            $uptimePercent = ($stat !== null && $stat['total'] > 0)
                ? round(($stat['up'] / $stat['total']) * 100, 2)
                : null;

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

        $heartbeatSummaryRow = HeartbeatMonitor::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN is_active = true AND current_status = 'up' THEN 1 ELSE 0 END) as healthy")
            ->selectRaw("SUM(CASE WHEN is_active = true AND current_status = 'down' THEN 1 ELSE 0 END) as down_count")
            ->selectRaw("SUM(CASE WHEN is_active = true AND current_status = 'pending' THEN 1 ELSE 0 END) as pending_count")
            ->selectRaw('SUM(CASE WHEN is_active = false THEN 1 ELSE 0 END) as paused')
            ->first();

        $heartbeatTotal = (int) ($heartbeatSummaryRow->total ?? 0);
        $allHeartbeatIds = $heartbeatTotal > 0
            ? HeartbeatMonitor::query()->pluck('id')->all()
            : [];

        $recentIncidents = ($allMonitorIds === [] && $allHeartbeatIds === [])
            ? []
            : Incident::query()
                ->where(static function ($q) use ($allMonitorIds, $allHeartbeatIds): void {
                    if ($allMonitorIds !== []) {
                        $q->whereIn('monitor_id', $allMonitorIds);
                    }
                    if ($allHeartbeatIds !== []) {
                        $q->orWhereIn('heartbeat_monitor_id', $allHeartbeatIds);
                    }
                })
                ->with(['monitor', 'heartbeatMonitor'])
                ->latest('started_at')
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(static fn (Incident $incident): array => [
                    'id' => $incident->id,
                    'sourceType' => $incident->source_type ?? Incident::SOURCE_WEBSITE,
                    'monitorId' => $incident->monitor_id,
                    'heartbeatMonitorId' => $incident->heartbeat_monitor_id,
                    'monitorName' => $incident->monitor?->name ?? $incident->heartbeatMonitor?->name ?? 'Monitor',
                    'status' => $incident->status === Incident::STATUS_OPEN ? 'ongoing' : 'resolved',
                    'summary' => $incident->description ?? $incident->title,
                    'startedAt' => $incident->started_at->toISOString(),
                    'resolvedAt' => $incident->resolved_at?->toISOString(),
                    'durationSeconds' => $incident->durationSeconds(),
                ])
                ->values()
                ->all();

        $latestChecks = $allMonitorIds === []
            ? collect()
            : MonitorCheck::query()
                ->whereIn('monitor_id', $allMonitorIds)
                ->with('monitor')
                ->latest('checked_at')
                ->latest('id')
                ->limit(8)
                ->get();

        $latestHeartbeatEvents = $allHeartbeatIds === []
            ? collect()
            : HeartbeatEvent::query()
                ->whereIn('heartbeat_monitor_id', $allHeartbeatIds)
                ->with('heartbeatMonitor')
                ->latest('received_at')
                ->latest('id')
                ->limit(5)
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

        foreach ($latestHeartbeatEvents as $hbEvent) {
            $hbName = $hbEvent->heartbeatMonitor?->name ?? 'Heartbeat';
            $clientUa = is_array($hbEvent->metadata) && is_string($hbEvent->metadata['user_agent'] ?? null)
                ? $hbEvent->metadata['user_agent']
                : null;
            $recentActivity[] = [
                'id' => "heartbeat-{$hbEvent->id}",
                'type' => 'heartbeat',
                'title' => "{$hbName} heartbeat received",
                'description' => $clientUa ? "Client: {$clientUa}" : 'External heartbeat ping recorded',
                'occurredAt' => $hbEvent->received_at->toISOString(),
            ];
        }

        $latestNotificationLogs = NotificationLog::query()
            ->with(['monitor', 'heartbeatMonitor'])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get();

        foreach ($latestNotificationLogs as $log) {
            $channelLabel = $log->channel === NotificationLog::CHANNEL_TELEGRAM ? 'Telegram' : 'Email';
            $targetName = $log->monitor?->name ?? $log->heartbeatMonitor?->name ?? $log->recipient;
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

        // Single conditional aggregation query for notification summary counts
        $notifAgg = NotificationLog::query()
            ->selectRaw('SUM(CASE WHEN status = ? AND created_at >= ? THEN 1 ELSE 0 END) as sent_count', [NotificationLog::STATUS_SENT, $since])
            ->selectRaw('SUM(CASE WHEN status = ? AND created_at >= ? THEN 1 ELSE 0 END) as failed_count', [NotificationLog::STATUS_FAILED, $since])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_count', [NotificationLog::STATUS_PENDING])
            ->first();

        $advRow = DB::selectOne(
            "SELECT
                (SELECT COUNT(*) FROM ssl_monitors WHERE deleted_at IS NULL AND current_status = ?) AS ssl_expiring_soon,
                (SELECT COUNT(*) FROM ssl_monitors WHERE deleted_at IS NULL AND current_status = ?) AS ssl_expired,
                (SELECT COUNT(*) FROM domain_monitors WHERE deleted_at IS NULL AND current_status = ?) AS domains_expiring_soon,
                (SELECT COUNT(*) FROM dns_monitors WHERE deleted_at IS NULL AND current_status IN (?, ?)) AS dns_changes_detected,
                (SELECT COUNT(*) FROM content_monitors WHERE deleted_at IS NULL AND current_status IN (?, ?, ?)) AS content_failures,
                (SELECT COUNT(*) FROM advanced_monitoring_incidents) AS adv_incidents_total",
            [
                SslMonitor::STATUS_EXPIRING_SOON,
                SslMonitor::STATUS_EXPIRED,
                DomainMonitor::STATUS_EXPIRING_SOON,
                DnsMonitor::STATUS_CHANGED,
                DnsMonitor::STATUS_MISSING,
                ContentMonitor::STATUS_FAILED,
                ContentMonitor::STATUS_CHANGED,
                ContentMonitor::STATUS_ERROR,
            ],
        );

        $sslExpiringSoon = (int) ($advRow->ssl_expiring_soon ?? 0);
        $sslExpired = (int) ($advRow->ssl_expired ?? 0);
        $domainsExpiringSoon = (int) ($advRow->domains_expiring_soon ?? 0);
        $dnsChangesDetected = (int) ($advRow->dns_changes_detected ?? 0);
        $slowWebsites = $activeMonitors->where('is_performance_degraded', true)->count();
        $contentFailures = (int) ($advRow->content_failures ?? 0);
        $recentAdvancedIncidents = ((int) ($advRow->adv_incidents_total ?? 0)) > 0
            ? AdvancedMonitoringIncident::query()
                ->latest('started_at')
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(static fn (AdvancedMonitoringIncident $inc): array => [
                    'id' => $inc->id,
                    'category' => $inc->category,
                    'subjectName' => $inc->subject_name,
                    'severity' => $inc->severity,
                    'title' => $inc->title,
                    'status' => $inc->status,
                    'startedAt' => $inc->started_at?->toISOString(),
                ])
                ->values()
                ->all()
            : [];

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
            'heartbeats' => [
                'total' => (int) ($heartbeatSummaryRow->total ?? 0),
                'healthy' => (int) ($heartbeatSummaryRow->healthy ?? 0),
                'down' => (int) ($heartbeatSummaryRow->down_count ?? 0),
                'pending' => (int) ($heartbeatSummaryRow->pending_count ?? 0),
                'paused' => (int) ($heartbeatSummaryRow->paused ?? 0),
            ],
            'advancedMonitoring' => [
                'sslExpiringSoon' => $sslExpiringSoon,
                'sslExpired' => $sslExpired,
                'domainsExpiringSoon' => $domainsExpiringSoon,
                'dnsChangesDetected' => $dnsChangesDetected,
                'slowWebsites' => $slowWebsites,
                'contentFailures' => $contentFailures,
                'recentIncidents' => $recentAdvancedIncidents,
            ],
            'notifications' => [
                'emailEnabled' => $notificationSetting->email_enabled,
                'telegramEnabled' => $notificationSetting->telegram_enabled,
                'sentCount' => (int) ($notifAgg->sent_count ?? 0),
                'failedCount' => (int) ($notifAgg->failed_count ?? 0),
                'pendingCount' => (int) ($notifAgg->pending_count ?? 0),
            ],
            'uptimeHistory' => $uptimeHistory,
            'responseTimeHistory' => $responseTimeHistory,
            'monitors' => $monitorRows,
            'recentIncidents' => $recentIncidents,
            'recentActivity' => array_slice($recentActivity, 0, 8),
        ]);
    }

    private function sqlBucketExpression(string $driver, string $range): string
    {
        if ($driver === 'sqlite') {
            return $range === '24h'
                ? "strftime('%Y-%m-%d %H:00:00', checked_at)"
                : "strftime('%Y-%m-%d 00:00:00', checked_at)";
        }

        if ($driver === 'pgsql') {
            return $range === '24h'
                ? "to_char(checked_at, 'YYYY-MM-DD HH24:00:00')"
                : "to_char(checked_at, 'YYYY-MM-DD 00:00:00')";
        }

        return $range === '24h'
            ? "DATE_FORMAT(checked_at, '%Y-%m-%d %H:00:00')"
            : "DATE_FORMAT(checked_at, '%Y-%m-%d 00:00:00')";
    }
}
