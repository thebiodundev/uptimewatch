<?php

namespace App\Services\AdvancedMonitoring;

use App\Models\AdvancedMonitoringIncident;
use App\Models\DomainCheckHistory;
use App\Models\DomainMonitor;
use App\Services\Reports\ReportCacheVersion;
use App\Services\StatusPages\StatusPageCacheVersion;

class DomainMonitoringService
{
    public function __construct(
        private readonly RdapClientInterface $rdap,
        private readonly MaintenanceSuppressionService $maintenance,
        private readonly AdvancedAlertDispatcherService $alerts,
    ) {}

    public function check(DomainMonitor $monitor, bool $bypassCache = false): DomainCheckHistory
    {
        $checkedAt = now()->utc();
        $rdapResult = $this->rdap->lookup($monitor->domain, $bypassCache);
        $suppressed = $this->maintenance->isUnderActiveMaintenance(null, $checkedAt);

        $rdapExpires = $rdapResult->succeeded ? $rdapResult->expiresAt : $monitor->rdap_expires_at;
        $manualExpires = $monitor->manual_expires_at;

        // Effective expiry: RDAP if available, otherwise administrator manual override, otherwise unknown (never fabricated!)
        if ($rdapExpires !== null) {
            $effectiveExpires = $rdapExpires;
            $expirySource = DomainMonitor::SOURCE_RDAP;
        } elseif ($manualExpires !== null) {
            $effectiveExpires = $manualExpires;
            $expirySource = DomainMonitor::SOURCE_MANUAL;
        } else {
            $effectiveExpires = null;
            $expirySource = DomainMonitor::SOURCE_UNKNOWN;
        }

        $daysRemaining = $effectiveExpires !== null
            ? (int) floor($checkedAt->diffInSeconds($effectiveExpires, false) / 86400)
            : null;

        $thresholds = $monitor->normalizedThresholds();
        $maxThreshold = max($thresholds);
        $matchedThreshold = null;

        if ($effectiveExpires === null) {
            $status = $rdapResult->succeeded ? DomainMonitor::STATUS_UNKNOWN : DomainMonitor::STATUS_ERROR;
        } elseif ($daysRemaining <= 0) {
            $status = DomainMonitor::STATUS_EXPIRED;
            $matchedThreshold = 0;
        } elseif ($daysRemaining <= $maxThreshold) {
            $status = DomainMonitor::STATUS_EXPIRING_SOON;
            foreach (array_reverse($thresholds) as $t) {
                if ($daysRemaining <= $t) {
                    $matchedThreshold = $t;
                    break;
                }
            }
        } else {
            $status = DomainMonitor::STATUS_ACTIVE;
        }

        $errorMessage = ! $rdapResult->succeeded
            ? $rdapResult->errorMessage
            : ($effectiveExpires === null ? 'RDAP registry did not return an expiration date. You may enter a manual expiry date.' : null);

        $previousStatus = $monitor->current_status;
        $previousThreshold = $monitor->last_alert_threshold;

        $history = DomainCheckHistory::query()->create([
            'domain_monitor_id' => $monitor->id,
            'status' => $status,
            'registrar' => $rdapResult->registrar ?? $monitor->registrar,
            'expires_at' => $effectiveExpires,
            'expiry_source' => $expirySource,
            'days_remaining' => $daysRemaining,
            'error_message' => $errorMessage,
            'checked_at' => $checkedAt,
        ]);

        $newAlertThreshold = $status === DomainMonitor::STATUS_ACTIVE
            ? null
            : ($suppressed ? $previousThreshold : ($matchedThreshold ?? $previousThreshold));

        $monitor->update([
            'current_status' => $status,
            'registrar' => $rdapResult->registrar ?? $monitor->registrar,
            'domain_status' => $rdapResult->statuses !== [] ? $rdapResult->statuses : $monitor->domain_status,
            'rdap_expires_at' => $rdapExpires,
            'effective_expires_at' => $effectiveExpires,
            'days_remaining' => $daysRemaining,
            'expiry_source' => $expirySource,
            'last_alert_threshold' => $newAlertThreshold,
            'last_checked_at' => $checkedAt,
            'next_check_at' => $checkedAt->copy()->addMinutes($monitor->check_interval_minutes),
            'last_error' => $errorMessage,
        ]);

        if ($status === DomainMonitor::STATUS_ACTIVE) {
            $resolved = $this->alerts->resolveOpenIncident(
                AdvancedMonitoringIncident::CATEGORY_DOMAIN,
                'domain_monitor',
                $monitor->id,
            );
            if ($resolved !== null && in_array($previousStatus, [DomainMonitor::STATUS_EXPIRING_SOON, DomainMonitor::STATUS_EXPIRED], true)) {
                $this->alerts->dispatchAlert(
                    policy: AdvancedAlertDispatcherService::POLICY_DOMAIN_EXPIRY,
                    title: "Domain Registration Renewed: {$monitor->domain}",
                    summary: "Domain {$monitor->domain} is active with {$daysRemaining} days remaining.",
                    dedupeKey: "domain:{$monitor->id}:recovered:{$resolved->id}",
                    isRecovery: true,
                    suppressedByMaintenance: $suppressed,
                );
            }
        } elseif ($status === DomainMonitor::STATUS_EXPIRING_SOON && $matchedThreshold !== null) {
            $incident = $this->alerts->openOrUpdateIncident(
                category: AdvancedMonitoringIncident::CATEGORY_DOMAIN,
                subjectType: 'domain_monitor',
                subjectId: $monitor->id,
                subjectName: $monitor->name,
                severity: $matchedThreshold <= 7 ? AdvancedMonitoringIncident::SEVERITY_CRITICAL : AdvancedMonitoringIncident::SEVERITY_WARNING,
                title: "Domain {$monitor->domain} expires in {$daysRemaining} day(s)",
                description: "Domain registration ({$expirySource}) expires on {$effectiveExpires?->format('Y-m-d')} UTC.",
                suppressedByMaintenance: $suppressed,
            );

            if ($previousThreshold === null || $matchedThreshold < $previousThreshold) {
                $this->alerts->dispatchAlert(
                    policy: AdvancedAlertDispatcherService::POLICY_DOMAIN_EXPIRY,
                    title: "Domain Expiring Soon ({$matchedThreshold}d threshold): {$monitor->domain}",
                    summary: "Domain {$monitor->domain} expires in {$daysRemaining} day(s) ({$effectiveExpires?->format('Y-m-d')} UTC).",
                    dedupeKey: "domain:{$monitor->id}:threshold:{$matchedThreshold}:inc:{$incident->id}",
                    suppressedByMaintenance: $suppressed,
                );
            }
        } elseif ($status === DomainMonitor::STATUS_EXPIRED) {
            $incident = $this->alerts->openOrUpdateIncident(
                category: AdvancedMonitoringIncident::CATEGORY_DOMAIN,
                subjectType: 'domain_monitor',
                subjectId: $monitor->id,
                subjectName: $monitor->name,
                severity: AdvancedMonitoringIncident::SEVERITY_CRITICAL,
                title: "Domain registration expired: {$monitor->domain}",
                description: "Domain {$monitor->domain} passed its expiry date ({$effectiveExpires?->format('Y-m-d')} UTC).",
                suppressedByMaintenance: $suppressed,
            );

            $this->alerts->dispatchAlert(
                policy: AdvancedAlertDispatcherService::POLICY_DOMAIN_EXPIRY,
                title: $incident->title,
                summary: $incident->description ?? 'Domain has expired.',
                dedupeKey: "domain:{$monitor->id}:expired:inc:{$incident->id}",
                suppressedByMaintenance: $suppressed,
            );
        }

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return $history;
    }
}
