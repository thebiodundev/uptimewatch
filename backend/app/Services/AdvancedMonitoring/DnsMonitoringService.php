<?php

namespace App\Services\AdvancedMonitoring;

use App\Models\AdvancedMonitoringIncident;
use App\Models\DnsChangeHistory;
use App\Models\DnsMonitor;
use App\Services\Reports\ReportCacheVersion;
use App\Services\StatusPages\StatusPageCacheVersion;
use Illuminate\Support\Str;

class DnsMonitoringService
{
    public function __construct(
        private readonly DnsLookupInterface $lookup,
        private readonly MaintenanceSuppressionService $maintenance,
        private readonly AdvancedAlertDispatcherService $alerts,
    ) {}

    /**
     * Normalize DNS record values deterministically so record ordering, trailing dots,
     * quotes, or whitespace never trigger false-positive change alerts.
     *
     * @param  array<int, string>  $values
     * @return array<int, string>
     */
    public static function normalizeRecords(array $values, string $recordType): array
    {
        $type = strtoupper(trim($recordType));
        $normalized = [];

        foreach ($values as $raw) {
            $value = trim((string) $raw);
            if ($value === '') {
                continue;
            }

            $value = match ($type) {
                'A' => Str::lower($value),
                'AAAA' => self::normalizeIpv6($value),
                'CNAME', 'NS' => rtrim(Str::lower($value), '.'),
                'MX' => self::normalizeMx($value),
                'TXT' => self::normalizeTxt($value),
                'CAA' => self::normalizeCaa($value),
                default => $value,
            };

            if ($value !== '') {
                $normalized[] = $value;
            }
        }

        $unique = array_values(array_unique($normalized));
        sort($unique, SORT_STRING);

        return $unique;
    }

    public function check(DnsMonitor $monitor): DnsChangeHistory
    {
        $checkedAt = now()->utc();
        $result = $this->lookup->query($monitor->domain, $monitor->record_type);
        $suppressed = $this->maintenance->isUnderActiveMaintenance(null, $checkedAt);

        $expected = self::normalizeRecords($monitor->expected_values ?? [], $monitor->record_type);
        $previousStatus = $monitor->current_status;

        if (! $result['succeeded']) {
            $status = DnsMonitor::STATUS_ERROR;
            $actual = [];
            $added = [];
            $removed = [];
            $errorMessage = $result['error'] ?? 'DNS lookup failed.';
            $diffSummary = $errorMessage;
        } else {
            $actual = self::normalizeRecords($result['records'], $monitor->record_type);
            $added = array_values(array_diff($actual, $expected));
            $removed = array_values(array_diff($expected, $actual));
            $errorMessage = null;

            if ($actual === [] && $expected !== []) {
                $status = DnsMonitor::STATUS_MISSING;
                $diffSummary = "No {$monitor->record_type} records found; expected ".count($expected).' record(s).';
            } elseif ($added !== [] || $removed !== []) {
                $status = DnsMonitor::STATUS_CHANGED;
                $diffSummary = $this->summarizeDiff($monitor->record_type, $added, $removed);
            } else {
                $status = DnsMonitor::STATUS_MATCHED;
                $diffSummary = null;
            }
        }

        $changed = in_array($status, [DnsMonitor::STATUS_CHANGED, DnsMonitor::STATUS_MISSING], true);

        $history = DnsChangeHistory::query()->create([
            'dns_monitor_id' => $monitor->id,
            'status' => $status,
            'expected_values' => $expected,
            'actual_values' => $actual,
            'added_values' => $added,
            'removed_values' => $removed,
            'diff_summary' => $diffSummary,
            'error_message' => $errorMessage,
            'checked_at' => $checkedAt,
        ]);

        $monitor->update([
            'expected_values' => $expected,
            'actual_values' => $actual,
            'current_status' => $status,
            'has_unacknowledged_change' => $changed,
            'last_changed_at' => $changed ? ($monitor->last_changed_at ?? $checkedAt) : $monitor->last_changed_at,
            'last_checked_at' => $checkedAt,
            'next_check_at' => $checkedAt->copy()->addMinutes($monitor->check_interval_minutes),
            'last_error' => $errorMessage,
        ]);

        if ($status === DnsMonitor::STATUS_MATCHED) {
            $resolved = $this->alerts->resolveOpenIncident(
                AdvancedMonitoringIncident::CATEGORY_DNS,
                'dns_monitor',
                $monitor->id,
            );
            if ($resolved !== null && in_array($previousStatus, [DnsMonitor::STATUS_CHANGED, DnsMonitor::STATUS_MISSING, DnsMonitor::STATUS_ERROR], true)) {
                $this->alerts->dispatchAlert(
                    policy: AdvancedAlertDispatcherService::POLICY_DNS_CHANGE,
                    title: "DNS Records Restored: {$monitor->domain} ({$monitor->record_type})",
                    summary: "DNS {$monitor->record_type} records for {$monitor->domain} match expected values again.",
                    dedupeKey: "dns:{$monitor->id}:recovered:{$resolved->id}",
                    isRecovery: true,
                    suppressedByMaintenance: $suppressed,
                );
            }
        } else {
            $severity = $status === DnsMonitor::STATUS_MISSING
                ? AdvancedMonitoringIncident::SEVERITY_CRITICAL
                : AdvancedMonitoringIncident::SEVERITY_WARNING;

            $title = match ($status) {
                DnsMonitor::STATUS_MISSING => "DNS {$monitor->record_type} records missing for {$monitor->domain}",
                DnsMonitor::STATUS_ERROR => "DNS resolution error for {$monitor->domain} ({$monitor->record_type})",
                default => "Unexpected DNS {$monitor->record_type} change detected on {$monitor->domain}",
            };

            $incident = $this->alerts->openOrUpdateIncident(
                category: AdvancedMonitoringIncident::CATEGORY_DNS,
                subjectType: 'dns_monitor',
                subjectId: $monitor->id,
                subjectName: $monitor->name,
                severity: $severity,
                title: $title,
                description: $diffSummary ?? 'DNS record mismatch detected.',
                suppressedByMaintenance: $suppressed,
            );

            $fingerprint = substr(hash('sha256', json_encode([$status, $actual]) ?: $status), 0, 12);

            $this->alerts->dispatchAlert(
                policy: AdvancedAlertDispatcherService::POLICY_DNS_CHANGE,
                title: $title,
                summary: $diffSummary ?? 'DNS records do not match expected values.',
                dedupeKey: "dns:{$monitor->id}:{$status}:{$fingerprint}:inc:{$incident->id}",
                suppressedByMaintenance: $suppressed,
            );
        }

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return $history;
    }

    /**
     * Acknowledge the currently resolved DNS records as the new expected baseline.
     */
    public function acknowledgeChange(DnsMonitor $monitor): DnsMonitor
    {
        $actual = self::normalizeRecords($monitor->actual_values ?? [], $monitor->record_type);

        $monitor->update([
            'expected_values' => $actual,
            'current_status' => DnsMonitor::STATUS_MATCHED,
            'has_unacknowledged_change' => false,
            'last_error' => null,
        ]);

        $this->alerts->resolveOpenIncident(
            AdvancedMonitoringIncident::CATEGORY_DNS,
            'dns_monitor',
            $monitor->id,
        );

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return $monitor->fresh();
    }

    private function summarizeDiff(string $recordType, array $added, array $removed): string
    {
        $parts = [];
        // Never include raw TXT values in alert/summary strings that might surface in logs or emails unnecessarily
        if ($recordType === 'TXT') {
            if ($added !== []) {
                $parts[] = count($added).' unexpected TXT record(s) added';
            }
            if ($removed !== []) {
                $parts[] = count($removed).' expected TXT record(s) missing';
            }

            return implode('; ', $parts).'.';
        }

        if ($added !== []) {
            $parts[] = 'Added: '.implode(', ', array_slice($added, 0, 5));
        }
        if ($removed !== []) {
            $parts[] = 'Missing: '.implode(', ', array_slice($removed, 0, 5));
        }

        return implode('; ', $parts);
    }

    private static function normalizeIpv6(string $value): string
    {
        $packed = @inet_pton($value);
        if ($packed === false) {
            return Str::lower($value);
        }

        $formatted = @inet_ntop($packed);

        return is_string($formatted) ? Str::lower($formatted) : Str::lower($value);
    }

    private static function normalizeMx(string $value): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim($value)) ?? trim($value);
        $parts = explode(' ', $collapsed, 2);
        if (count($parts) === 2 && ctype_digit($parts[0])) {
            return ((int) $parts[0]).' '.rtrim(Str::lower($parts[1]), '.');
        }

        return rtrim(Str::lower($collapsed), '.');
    }

    private static function normalizeTxt(string $value): string
    {
        $trimmed = trim($value);
        if (str_starts_with($trimmed, '"') && str_ends_with($trimmed, '"') && strlen($trimmed) >= 2) {
            $trimmed = substr($trimmed, 1, -1);
        }

        return trim($trimmed);
    }

    private static function normalizeCaa(string $value): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim($value)) ?? trim($value);
        $parts = explode(' ', $collapsed, 3);
        if (count($parts) === 3) {
            $val = trim($parts[2], "\"' ");

            return ((int) $parts[0]).' '.Str::lower($parts[1]).' '.Str::lower($val);
        }

        return Str::lower($collapsed);
    }
}
