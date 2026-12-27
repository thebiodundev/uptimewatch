<?php

namespace App\Services\AdvancedMonitoring;

use App\Models\AdvancedMonitoringIncident;
use App\Models\SslCheckHistory;
use App\Models\SslMonitor;
use App\Services\Reports\ReportCacheVersion;
use App\Services\StatusPages\StatusPageCacheVersion;

class SslMonitoringService
{
    public function __construct(
        private readonly SslInspectorInterface $inspector,
        private readonly MaintenanceSuppressionService $maintenance,
        private readonly AdvancedAlertDispatcherService $alerts,
    ) {}

    public function check(SslMonitor $monitor): SslCheckHistory
    {
        $result = $this->inspector->inspect($monitor->hostname, $monitor->port);
        $checkedAt = now()->utc();
        $suppressed = $this->maintenance->isUnderActiveMaintenance($monitor->monitor_id, $checkedAt);

        $daysRemaining = null;
        if ($result->expiresAt !== null) {
            $daysRemaining = (int) floor($checkedAt->diffInSeconds($result->expiresAt, false) / 86400);
        }

        $thresholds = $monitor->normalizedThresholds();
        $maxThreshold = max($thresholds);
        $status = $result->status;

        if ($result->valid && $daysRemaining !== null) {
            if ($daysRemaining <= 0) {
                $status = SslMonitor::STATUS_EXPIRED;
            } elseif ($daysRemaining <= $maxThreshold) {
                $status = SslMonitor::STATUS_EXPIRING_SOON;
            } else {
                $status = SslMonitor::STATUS_VALID;
            }
        }

        $matchedThreshold = null;
        if ($daysRemaining !== null && $daysRemaining > 0) {
            // Find the tightest crossed threshold (e.g. days=6 with thresholds [30,14,7,3,1] -> threshold 7)
            foreach (array_reverse($thresholds) as $t) {
                if ($daysRemaining <= $t) {
                    $matchedThreshold = $t;
                    break;
                }
            }
        } elseif ($status === SslMonitor::STATUS_EXPIRED) {
            $matchedThreshold = 0;
        }

        $previousStatus = $monitor->current_status;
        $previousThreshold = $monitor->last_alert_threshold;

        $history = SslCheckHistory::query()->create([
            'ssl_monitor_id' => $monitor->id,
            'status' => $status,
            'issuer' => $result->issuer,
            'subject' => $result->subject,
            'expires_at' => $result->expiresAt,
            'days_remaining' => $daysRemaining,
            'error_message' => $result->errorMessage,
            'checked_at' => $checkedAt,
        ]);

        $newLastAlertThreshold = $status === SslMonitor::STATUS_VALID
            ? null
            : ($suppressed ? $previousThreshold : ($matchedThreshold ?? $previousThreshold));

        $monitor->update([
            'current_status' => $status,
            'issuer' => $result->issuer ?? $monitor->issuer,
            'subject' => $result->subject ?? $monitor->subject,
            'san_list' => $result->sanList !== [] ? $result->sanList : $monitor->san_list,
            'valid_from_at' => $result->validFrom ?? $monitor->valid_from_at,
            'expires_at' => $result->expiresAt ?? $monitor->expires_at,
            'days_remaining' => $daysRemaining,
            'last_alert_threshold' => $newLastAlertThreshold,
            'last_checked_at' => $checkedAt,
            'next_check_at' => $checkedAt->copy()->addMinutes($monitor->check_interval_minutes),
            'last_error' => $result->errorMessage,
        ]);

        if ($status === SslMonitor::STATUS_VALID) {
            $resolved = $this->alerts->resolveOpenIncident(
                AdvancedMonitoringIncident::CATEGORY_SSL,
                'ssl_monitor',
                $monitor->id,
            );
            if ($resolved !== null && in_array($previousStatus, [SslMonitor::STATUS_EXPIRING_SOON, SslMonitor::STATUS_EXPIRED, SslMonitor::STATUS_INVALID, SslMonitor::STATUS_ERROR], true)) {
                $this->alerts->dispatchAlert(
                    policy: AdvancedAlertDispatcherService::POLICY_SSL_EXPIRY,
                    title: "SSL Certificate Healthy: {$monitor->name}",
                    summary: "SSL certificate for {$monitor->hostname} is valid and has {$daysRemaining} days remaining.",
                    dedupeKey: "ssl:{$monitor->id}:recovered:{$resolved->id}",
                    isRecovery: true,
                    suppressedByMaintenance: $suppressed,
                );
            }
        } elseif ($status === SslMonitor::STATUS_EXPIRING_SOON && $matchedThreshold !== null) {
            $incident = $this->alerts->openOrUpdateIncident(
                category: AdvancedMonitoringIncident::CATEGORY_SSL,
                subjectType: 'ssl_monitor',
                subjectId: $monitor->id,
                subjectName: $monitor->name,
                severity: $matchedThreshold <= 7 ? AdvancedMonitoringIncident::SEVERITY_CRITICAL : AdvancedMonitoringIncident::SEVERITY_WARNING,
                title: "SSL certificate for {$monitor->hostname} expires in {$daysRemaining} day(s)",
                description: "Certificate issued by ".($result->issuer ?? 'unknown issuer')." expires on {$result->expiresAt?->format('Y-m-d')} UTC.",
                suppressedByMaintenance: $suppressed,
            );

            if ($previousThreshold === null || $matchedThreshold < $previousThreshold) {
                $this->alerts->dispatchAlert(
                    policy: AdvancedAlertDispatcherService::POLICY_SSL_EXPIRY,
                    title: "SSL Expiring Soon ({$matchedThreshold}d threshold): {$monitor->name}",
                    summary: "Certificate for {$monitor->hostname} expires in {$daysRemaining} day(s) ({$result->expiresAt?->format('Y-m-d')} UTC).",
                    dedupeKey: "ssl:{$monitor->id}:threshold:{$matchedThreshold}:inc:{$incident->id}",
                    suppressedByMaintenance: $suppressed,
                );
            }
        } else {
            $policy = $status === SslMonitor::STATUS_EXPIRED
                ? AdvancedAlertDispatcherService::POLICY_SSL_EXPIRY
                : AdvancedAlertDispatcherService::POLICY_SSL_ERROR;

            $incident = $this->alerts->openOrUpdateIncident(
                category: AdvancedMonitoringIncident::CATEGORY_SSL,
                subjectType: 'ssl_monitor',
                subjectId: $monitor->id,
                subjectName: $monitor->name,
                severity: AdvancedMonitoringIncident::SEVERITY_CRITICAL,
                title: $status === SslMonitor::STATUS_EXPIRED
                    ? "SSL certificate expired for {$monitor->hostname}"
                    : "SSL certificate check failed for {$monitor->hostname}",
                description: $result->errorMessage ?? 'SSL certificate validation failed.',
                suppressedByMaintenance: $suppressed,
            );

            $this->alerts->dispatchAlert(
                policy: $policy,
                title: $incident->title,
                summary: $incident->description ?? 'SSL validation failed.',
                dedupeKey: "ssl:{$monitor->id}:{$status}:inc:{$incident->id}",
                suppressedByMaintenance: $suppressed,
            );
        }

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return $history;
    }
}
