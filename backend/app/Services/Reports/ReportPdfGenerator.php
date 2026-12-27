<?php

namespace App\Services\Reports;

use App\Models\Monitor;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

class ReportPdfGenerator
{
    public function __construct(
        private readonly ReportAnalyticsService $analytics,
    ) {}

    public function download(
        ReportDateRange $range,
        ?Monitor $monitor = null,
        ?float $slaTargetOverride = null,
    ): Response {
        $payload = $this->analytics->pdfPayload($range, $monitor, $slaTargetOverride);

        $pdf = Pdf::loadView('reports.uptime-report', [
            'report' => $payload,
            'uptimeSvg' => $this->buildUptimeSvg($payload['trends']['uptime']),
            'latencySvg' => $this->buildLatencySvg($payload['trends']['response_times']),
            'formatDuration' => self::formatDuration(...),
        ])
            ->setPaper('a4', 'portrait')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true);

        $scopeSlug = $monitor !== null ? $monitor->name : 'all-monitors';
        $filename = CsvCellSanitizer::safeFilename(
            "uptimewatch-report-{$scopeSlug}-{$range->preset}-".now()->format('Ymd'),
            'pdf',
        );

        return response($pdf->output(), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public static function formatDuration(int $seconds): string
    {
        $abs = abs($seconds);
        $sign = $seconds < 0 ? '-' : '';

        if ($abs < 60) {
            return "{$sign}{$abs}s";
        }

        $days = intdiv($abs, 86400);
        $hours = intdiv($abs % 86400, 3600);
        $minutes = intdiv($abs % 3600, 60);
        $remSeconds = $abs % 60;

        $parts = [];
        if ($days > 0) {
            $parts[] = "{$days}d";
        }
        if ($hours > 0) {
            $parts[] = "{$hours}h";
        }
        if ($minutes > 0) {
            $parts[] = "{$minutes}m";
        }
        if ($remSeconds > 0 && $days === 0) {
            $parts[] = "{$remSeconds}s";
        }

        return $sign.implode(' ', $parts);
    }

    /**
     * Generates a lightweight inline SVG line chart for real uptime trend points.
     * Returns null when fewer than 2 points exist (never invents data).
     *
     * @param  array<int, array<string, mixed>>  $points
     */
    private function buildUptimeSvg(array $points): ?string
    {
        $valid = array_values(array_filter(
            $points,
            static fn (array $p): bool => isset($p['uptime_percent']) && $p['uptime_percent'] !== null,
        ));

        if (count($valid) < 2) {
            return null;
        }

        $width = 500;
        $height = 110;
        $padX = 12;
        $padY = 12;
        $usableW = $width - ($padX * 2);
        $usableH = $height - ($padY * 2);
        $count = count($valid);

        $coords = [];
        foreach ($valid as $idx => $point) {
            $x = $padX + ($usableW * ($idx / max(1, $count - 1)));
            $val = max(0.0, min(100.0, (float) $point['uptime_percent']));
            $y = $padY + $usableH - (($val / 100.0) * $usableH);
            $coords[] = sprintf('%.1f,%.1f', $x, $y);
        }

        $polyline = implode(' ', $coords);

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.$height.'" viewBox="0 0 '.$width.' '.$height.'">'
            .'<rect x="0" y="0" width="'.$width.'" height="'.$height.'" fill="#f8fafc" stroke="#e2e8f0" rx="6"/>'
            .'<line x1="'.$padX.'" y1="'.$padY.'" x2="'.($width - $padX).'" y2="'.$padY.'" stroke="#e2e8f0" stroke-dasharray="3,3"/>'
            .'<line x1="'.$padX.'" y1="'.($height / 2).'" x2="'.($width - $padX).'" y2="'.($height / 2).'" stroke="#e2e8f0" stroke-dasharray="3,3"/>'
            .'<polyline fill="none" stroke="#10b981" stroke-width="2" points="'.$polyline.'"/>'
            .'</svg>';
    }

    /**
     * Generates a lightweight inline SVG line chart for real response-time trend points.
     *
     * @param  array<int, array<string, mixed>>  $points
     */
    private function buildLatencySvg(array $points): ?string
    {
        $valid = array_values(array_filter(
            $points,
            static fn (array $p): bool => isset($p['average_ms']) && $p['average_ms'] !== null,
        ));

        if (count($valid) < 2) {
            return null;
        }

        $values = array_map(static fn (array $p): float => (float) $p['average_ms'], $valid);
        $maxVal = max($values);
        $minVal = min($values);
        $spread = max(1.0, $maxVal - $minVal);

        $width = 500;
        $height = 110;
        $padX = 12;
        $padY = 12;
        $usableW = $width - ($padX * 2);
        $usableH = $height - ($padY * 2);
        $count = count($valid);

        $coords = [];
        foreach ($valid as $idx => $point) {
            $x = $padX + ($usableW * ($idx / max(1, $count - 1)));
            $val = (float) $point['average_ms'];
            $y = $padY + $usableH - ((($val - $minVal) / $spread) * $usableH);
            $coords[] = sprintf('%.1f,%.1f', $x, $y);
        }

        $polyline = implode(' ', $coords);

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.$height.'" viewBox="0 0 '.$width.' '.$height.'">'
            .'<rect x="0" y="0" width="'.$width.'" height="'.$height.'" fill="#f8fafc" stroke="#e2e8f0" rx="6"/>'
            .'<line x1="'.$padX.'" y1="'.($height / 2).'" x2="'.($width - $padX).'" y2="'.($height / 2).'" stroke="#e2e8f0" stroke-dasharray="3,3"/>'
            .'<polyline fill="none" stroke="#2563eb" stroke-width="2" points="'.$polyline.'"/>'
            .'</svg>';
    }
}
