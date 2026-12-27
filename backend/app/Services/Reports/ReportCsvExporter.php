<?php

namespace App\Services\Reports;

use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportCsvExporter
{
    public const TYPE_CHECKS = 'checks';

    public const TYPE_INCIDENTS = 'incidents';

    public const TYPE_UPTIME = 'uptime';

    public const TYPE_RESPONSE_TIMES = 'response_times';

    public const TYPE_MONITORS = 'monitors';

    public function __construct(
        private readonly ReportAnalyticsService $analytics,
    ) {}

    public function stream(
        string $type,
        ReportDateRange $range,
        ?Monitor $monitor = null,
        ?float $slaTargetOverride = null,
    ): StreamedResponse {
        $scopeSlug = $monitor !== null ? $monitor->name : 'all-monitors';
        $filename = CsvCellSanitizer::safeFilename(
            "uptimewatch-{$type}-{$scopeSlug}-{$range->preset}-".now()->format('Ymd'),
            'csv',
        );

        $maxRows = max(1, (int) config('reports.exports.max_csv_rows', 100000));

        return new StreamedResponse(function () use ($type, $range, $monitor, $slaTargetOverride, $maxRows): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM for clean UTF-8 handling across spreadsheet tools
            fwrite($handle, "\xEF\xBB\xBF");

            match ($type) {
                self::TYPE_CHECKS => $this->writeChecks($handle, $range, $monitor, $maxRows),
                self::TYPE_INCIDENTS => $this->writeIncidents($handle, $range, $monitor, $maxRows),
                self::TYPE_RESPONSE_TIMES => $this->writeResponseTimes($handle, $range, $monitor),
                self::TYPE_UPTIME => $this->writeUptimeSummaries($handle, $range, $monitor, $slaTargetOverride),
                default => $this->writeMonitorPerformance($handle, $range, $monitor, $slaTargetOverride),
            };

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * @param  resource  $handle
     */
    private function writeChecks($handle, ReportDateRange $range, ?Monitor $monitor, int $maxRows): void
    {
        $this->writeCsvRow($handle, [
            'Check ID',
            'Monitor ID',
            'Monitor Name',
            'URL',
            'Status',
            'HTTP Status Code',
            'Response Time (ms)',
            'Error Message',
            'Checked At (UTC)',
        ]);

        $monitors = $this->analytics->resolveScopeMonitors($monitor)->keyBy('id');
        $monitorIds = $monitors->keys()->all();
        if ($monitorIds === []) {
            return;
        }

        $query = MonitorCheck::query()
            ->whereIn('monitor_id', $monitorIds)
            ->whereBetween('checked_at', [$range->startUtc, $range->endUtc])
            ->orderByDesc('checked_at')
            ->orderByDesc('id')
            ->limit($maxRows);

        foreach ($query->cursor() as $check) {
            /** @var ?Monitor $m */
            $m = $monitors->get($check->monitor_id);
            $this->writeCsvRow($handle, [
                $check->id,
                $check->monitor_id,
                $m?->name ?? '',
                $m?->url ?? '',
                $check->status,
                $check->http_status_code,
                $check->response_time_ms,
                $check->error_message,
                $check->checked_at->utc()->toISOString(),
            ]);
        }
    }

    /**
     * @param  resource  $handle
     */
    private function writeIncidents($handle, ReportDateRange $range, ?Monitor $monitor, int $maxRows): void
    {
        $this->writeCsvRow($handle, [
            'Incident ID',
            'Monitor ID',
            'Monitor Name',
            'URL',
            'Title',
            'Description',
            'Status',
            'Started At (UTC)',
            'Resolved At (UTC)',
            'Duration (seconds)',
        ]);

        $monitors = $this->analytics->resolveScopeMonitors($monitor);
        $incidents = $this->analytics->fetchOverlappingIncidents($monitors->pluck('id')->all(), $range)->take($maxRows);

        foreach ($incidents as $incident) {
            $end = $incident->resolved_at ?? $range->evaluationTimeUtc;
            $duration = max(0, (int) $incident->started_at->diffInSeconds($end, false));

            $this->writeCsvRow($handle, [
                $incident->id,
                $incident->monitor_id,
                $incident->monitor?->name ?? '',
                $incident->monitor?->url ?? '',
                $incident->title,
                $incident->description,
                $incident->status,
                $incident->started_at->utc()->toISOString(),
                $incident->resolved_at?->utc()->toISOString() ?? '',
                $duration,
            ]);
        }
    }

    /**
     * @param  resource  $handle
     */
    private function writeUptimeSummaries($handle, ReportDateRange $range, ?Monitor $monitor, ?float $slaTargetOverride): void
    {
        $overview = $this->analytics->overview($range, $monitor, $slaTargetOverride);

        $this->writeCsvRow($handle, [
            'Monitor ID',
            'Monitor Name',
            'URL',
            'Active',
            'Current Status',
            'Uptime (%)',
            'Total Checks',
            'Successful Checks',
            'Failed Checks',
            'SLA Target (%)',
            'SLA Status',
            'Report From (UTC)',
            'Report To (UTC)',
        ]);

        foreach ($overview['monitors'] as $row) {
            $this->writeCsvRow($handle, [
                $row['monitor_id'],
                $row['name'],
                $row['url'],
                $row['is_active'] ? 'yes' : 'no',
                $row['current_status'],
                $row['uptime_percent'] !== null ? number_format($row['uptime_percent'], 3, '.', '') : '',
                $row['total_checks'],
                $row['successful_checks'],
                $row['failed_checks'],
                number_format($row['sla_target_percent'], 3, '.', ''),
                $row['sla_status'],
                $range->startUtc->toISOString(),
                $range->endUtc->toISOString(),
            ]);
        }
    }

    /**
     * @param  resource  $handle
     */
    private function writeResponseTimes($handle, ReportDateRange $range, ?Monitor $monitor): void
    {
        $data = $this->analytics->responseTimesReport($range, $monitor);

        $this->writeCsvRow($handle, [
            'Bucket (UTC)',
            'Label',
            'Granularity',
            'Average Response Time (ms)',
            'Min Response Time (ms)',
            'Max Response Time (ms)',
            'Sample Count',
        ]);

        foreach ($data['trends'] as $point) {
            $this->writeCsvRow($handle, [
                $point['timestamp'],
                $point['label'],
                $range->granularity,
                $point['average_ms'],
                $point['min_ms'],
                $point['max_ms'],
                $point['samples'],
            ]);
        }
    }

    /**
     * @param  resource  $handle
     */
    private function writeMonitorPerformance($handle, ReportDateRange $range, ?Monitor $monitor, ?float $slaTargetOverride): void
    {
        $overview = $this->analytics->overview($range, $monitor, $slaTargetOverride);

        $this->writeCsvRow($handle, [
            'Monitor ID',
            'Monitor Name',
            'URL',
            'Active',
            'Current Status',
            'Uptime (%)',
            'Total Checks',
            'Successful Checks',
            'Failed Checks',
            'Avg Response Time (ms)',
            'Min Response Time (ms)',
            'Max Response Time (ms)',
            'Incidents',
            'Open Incidents',
            'Downtime (seconds)',
            'SLA Target (%)',
            'SLA Status',
            'Last Checked At (UTC)',
        ]);

        foreach ($overview['monitors'] as $row) {
            $this->writeCsvRow($handle, [
                $row['monitor_id'],
                $row['name'],
                $row['url'],
                $row['is_active'] ? 'yes' : 'no',
                $row['current_status'],
                $row['uptime_percent'] !== null ? number_format($row['uptime_percent'], 3, '.', '') : '',
                $row['total_checks'],
                $row['successful_checks'],
                $row['failed_checks'],
                $row['average_response_time_ms'],
                $row['min_response_time_ms'],
                $row['max_response_time_ms'],
                $row['incident_count'],
                $row['open_incidents'],
                $row['total_downtime_seconds'],
                number_format($row['sla_target_percent'], 3, '.', ''),
                $row['sla_status'],
                $row['last_checked_at'] ?? '',
            ]);
        }
    }

    /**
     * @param  resource  $handle
     * @param  array<int, mixed>  $values
     */
    private function writeCsvRow($handle, array $values): void
    {
        fputcsv($handle, CsvCellSanitizer::sanitizeRow($values), ',', '"', '');
    }
}
