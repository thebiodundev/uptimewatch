<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>UptimeWatch Report</title>
    <style>
        @page {
            margin: 72px 36px 58px 36px;
        }

        body {
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            font-size: 10px;
            color: #0f172a;
            line-height: 1.45;
            margin: 0;
        }

        header {
            position: fixed;
            top: -54px;
            left: 0;
            right: 0;
            height: 40px;
            border-bottom: 1.5px solid #e2e8f0;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
        }

        .brand {
            font-size: 13px;
            font-weight: bold;
            color: #0f172a;
            letter-spacing: 0.4px;
        }

        .brand-accent {
            color: #059669;
        }

        .header-meta {
            text-align: right;
            font-size: 8.5px;
            color: #64748b;
        }

        footer {
            position: fixed;
            bottom: -40px;
            left: 0;
            right: 0;
            height: 28px;
            border-top: 1px solid #e2e8f0;
            font-size: 8.5px;
            color: #64748b;
            padding-top: 6px;
        }

        h1 {
            font-size: 17px;
            margin: 0 0 4px 0;
            color: #0f172a;
        }

        h2 {
            font-size: 11.5px;
            margin: 18px 0 8px 0;
            padding-bottom: 4px;
            border-bottom: 1px solid #e2e8f0;
            color: #0f172a;
            page-break-after: avoid;
        }

        .subtitle {
            font-size: 9.5px;
            color: #475569;
            margin-bottom: 14px;
        }

        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 12px -6px;
        }

        .kpi-cell {
            width: 25%;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 5px;
            padding: 8px 10px;
            vertical-align: top;
        }

        .kpi-label {
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #64748b;
            margin-bottom: 3px;
        }

        .kpi-value {
            font-size: 14px;
            font-weight: bold;
            color: #0f172a;
        }

        .kpi-sub {
            font-size: 8px;
            color: #64748b;
            margin-top: 2px;
        }

        .badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 999px;
            font-size: 8px;
            font-weight: bold;
        }

        .badge-ok {
            background: #dcfce7;
            color: #166534;
        }

        .badge-error {
            background: #fee2e2;
            color: #991b1b;
        }

        .badge-neutral {
            background: #f1f5f9;
            color: #475569;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
            font-size: 9px;
        }

        .data-table th {
            background: #f1f5f9;
            color: #334155;
            font-weight: bold;
            text-align: left;
            padding: 6px 7px;
            border-bottom: 1px solid #cbd5e1;
            font-size: 8px;
            text-transform: uppercase;
        }

        .data-table td {
            padding: 5.5px 7px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .num {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }

        .muted {
            color: #64748b;
        }

        .note-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 3px solid #059669;
            padding: 8px 10px;
            margin-top: 8px;
            font-size: 8.5px;
            color: #475569;
        }

        .chart-wrap {
            margin: 6px 0 10px 0;
            text-align: center;
        }

        .page-break-avoid {
            page-break-inside: avoid;
        }
    </style>
</head>
<body>
    <header>
        <table class="header-table">
            <tr>
                <td class="brand">
                    <span class="brand-accent">UPTIMEWATCH</span> REPORT
                </td>
                <td class="header-meta">
                    Generated: {{ $report['generated_at_display'] }}<br>
                    Range: {{ $report['range']['label'] }} ({{ $report['range']['timezone'] }})
                </td>
            </tr>
        </table>
    </header>

    <footer>
        <span>UptimeWatch — Self-Hosted Website Monitoring · {{ $report['range']['from_display'] }} to {{ $report['range']['to_display'] }}</span>
    </footer>

    <script type="text/php">
        if (isset($pdf)) {
            $font = $fontMetrics->getFont("DejaVu Sans", "normal");
            $pdf->page_text(500, 812, "Page {PAGE_NUM} of {PAGE_COUNT}", $font, 8, array(0.39, 0.45, 0.55));
        }
    </script>

    <h1>
        @if($report['monitor'])
            Monitor Availability Report: {{ $report['monitor']['name'] }}
        @else
            Website Availability &amp; Performance Report
        @endif
    </h1>
    <div class="subtitle">
        @if($report['monitor'])
            Target URL: <strong>{{ $report['monitor']['url'] }}</strong> ·
            Status: <strong>{{ strtoupper($report['monitor']['is_active'] ? $report['monitor']['current_status'] : 'paused') }}</strong> ·
        @else
            Scope: <strong>All Monitors ({{ $report['summary']['monitors_in_scope'] }} configured, {{ $report['summary']['monitors_with_checks'] }} with checks)</strong> ·
        @endif
        Window: {{ $report['range']['from_display'] }} – {{ $report['range']['to_display'] }}
    </div>

    {{-- Summary KPIs --}}
    <table class="kpi-table page-break-avoid">
        <tr>
            <td class="kpi-cell">
                <div class="kpi-label">Overall Uptime</div>
                <div class="kpi-value">
                    {{ $report['summary']['overall_uptime_percent'] !== null ? number_format($report['summary']['overall_uptime_percent'], 2).'%' : 'No data' }}
                </div>
                <div class="kpi-sub">
                    {{ number_format($report['summary']['successful_checks']) }} / {{ number_format($report['summary']['total_checks']) }} checks passed
                </div>
            </td>
            <td class="kpi-cell">
                <div class="kpi-label">Avg Response Time</div>
                <div class="kpi-value">
                    {{ $report['response_times']['average_ms'] !== null ? number_format($report['response_times']['average_ms']).' ms' : '—' }}
                </div>
                <div class="kpi-sub">
                    Min {{ $report['response_times']['min_ms'] !== null ? $report['response_times']['min_ms'].'ms' : '—' }}
                    · Max {{ $report['response_times']['max_ms'] !== null ? $report['response_times']['max_ms'].'ms' : '—' }}
                </div>
            </td>
            <td class="kpi-cell">
                <div class="kpi-label">Incidents</div>
                <div class="kpi-value">{{ number_format($report['incidents_summary']['total_incidents']) }}</div>
                <div class="kpi-sub">
                    {{ $report['incidents_summary']['open_incidents'] }} open · {{ $report['incidents_summary']['resolved_incidents'] }} resolved
                </div>
            </td>
            <td class="kpi-cell">
                <div class="kpi-label">SLA Target ({{ number_format($report['sla']['effective_target_percent'], 2) }}%)</div>
                <div class="kpi-value">
                    @if($report['sla']['status'] === 'achieved')
                        <span class="badge badge-ok">ACHIEVED</span>
                    @elseif($report['sla']['status'] === 'missed')
                        <span class="badge badge-error">MISSED</span>
                    @else
                        <span class="badge badge-neutral">INSUFFICIENT DATA</span>
                    @endif
                </div>
                <div class="kpi-sub">
                    Downtime: {{ $formatDuration($report['sla']['actual_downtime_seconds']) }} / {{ $formatDuration($report['sla']['allowed_downtime_seconds']) }}
                </div>
            </td>
        </tr>
    </table>

    {{-- SLA & Downtime Budget Summary --}}
    <div class="page-break-avoid">
        <h2>SLA &amp; Downtime Budget Summary</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Metric</th>
                    <th class="num">Value</th>
                    <th>Metric</th>
                    <th class="num">Value</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Target Availability</td>
                    <td class="num">{{ number_format($report['sla']['effective_target_percent'], 3) }}%</td>
                    <td>Allowed Downtime Budget</td>
                    <td class="num">{{ $formatDuration($report['sla']['allowed_downtime_seconds']) }}</td>
                </tr>
                <tr>
                    <td>Actual Availability (Check-based)</td>
                    <td class="num">
                        {{ $report['sla']['actual_availability_percent'] !== null ? number_format($report['sla']['actual_availability_percent'], 3).'%' : 'Insufficient data' }}
                    </td>
                    <td>Recorded Incident Downtime</td>
                    <td class="num">{{ $formatDuration($report['sla']['actual_downtime_seconds']) }}</td>
                </tr>
                <tr>
                    <td>Availability Difference</td>
                    <td class="num">
                        @if($report['sla']['availability_difference_percent'] !== null)
                            {{ $report['sla']['availability_difference_percent'] >= 0 ? '+' : '' }}{{ number_format($report['sla']['availability_difference_percent'], 3) }}%
                        @else
                            —
                        @endif
                    </td>
                    <td>Remaining Downtime Budget</td>
                    <td class="num">{{ $formatDuration($report['sla']['remaining_downtime_budget_seconds']) }}</td>
                </tr>
            </tbody>
        </table>
        <div class="note-box">
            @foreach($report['sla']['measurement_model']['limitations'] as $note)
                <div>• {{ $note }}</div>
            @endforeach
        </div>
    </div>

    {{-- Response-Time Analytics & Trends --}}
    <div class="page-break-avoid">
        <h2>Response-Time Statistics &amp; Trends ({{ ucfirst($report['trends']['granularity']) }})</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Samples</th>
                    <th class="num">Average</th>
                    <th class="num">Min</th>
                    <th class="num">Median (P50)</th>
                    <th class="num">P95</th>
                    <th class="num">P99</th>
                    <th class="num">Max</th>
                    <th class="num">vs Previous Period</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>{{ number_format($report['response_times']['sample_count']) }}</td>
                    <td class="num">{{ $report['response_times']['average_ms'] !== null ? $report['response_times']['average_ms'].' ms' : '—' }}</td>
                    <td class="num">{{ $report['response_times']['min_ms'] !== null ? $report['response_times']['min_ms'].' ms' : '—' }}</td>
                    <td class="num">{{ $report['response_times']['median_ms'] !== null ? $report['response_times']['median_ms'].' ms' : '—' }}</td>
                    <td class="num">{{ $report['response_times']['p95_ms'] !== null ? $report['response_times']['p95_ms'].' ms' : '—' }}</td>
                    <td class="num">{{ $report['response_times']['p99_ms'] !== null ? $report['response_times']['p99_ms'].' ms' : '—' }}</td>
                    <td class="num">{{ $report['response_times']['max_ms'] !== null ? $report['response_times']['max_ms'].' ms' : '—' }}</td>
                    <td class="num">
                        @if($report['response_times']['comparison']['delta_ms'] !== null)
                            {{ $report['response_times']['comparison']['delta_ms'] >= 0 ? '+' : '' }}{{ $report['response_times']['comparison']['delta_ms'] }} ms
                        @else
                            No prior data
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>

        @if($uptimeSvg)
            <div class="chart-wrap">
                <div class="muted" style="font-size: 8px; margin-bottom: 3px;">Availability Trend (%) — {{ count($report['trends']['uptime']) }} observed {{ $report['trends']['granularity'] }} bucket(s)</div>
                <img src="data:image/svg+xml;base64,{{ base64_encode($uptimeSvg) }}" alt="Uptime trend chart" style="width: 100%; max-width: 500px;">
            </div>
        @endif

        @if($latencySvg)
            <div class="chart-wrap">
                <div class="muted" style="font-size: 8px; margin-bottom: 3px;">Average Response Time Trend (ms) — {{ count($report['trends']['response_times']) }} observed {{ $report['trends']['granularity'] }} bucket(s)</div>
                <img src="data:image/svg+xml;base64,{{ base64_encode($latencySvg) }}" alt="Latency trend chart" style="width: 100%; max-width: 500px;">
            </div>
        @endif
    </div>

    {{-- Monitor Performance Table --}}
    @if(! $report['monitor'])
        <h2>Monitor Performance Breakdown</h2>
        @if(count($report['monitors']) === 0)
            <p class="muted">No monitors are currently registered.</p>
        @else
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Website</th>
                        <th class="num">Uptime</th>
                        <th class="num">Checks (Pass/Fail)</th>
                        <th class="num">Avg Latency</th>
                        <th class="num">Incidents</th>
                        <th class="num">Downtime</th>
                        <th>SLA</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($report['monitors'] as $row)
                        <tr>
                            <td>
                                <strong>{{ $row['name'] }}</strong><br>
                                <span class="muted">{{ $row['url'] }}</span>
                            </td>
                            <td class="num">
                                {{ $row['uptime_percent'] !== null ? number_format($row['uptime_percent'], 2).'%' : 'No data' }}
                            </td>
                            <td class="num">
                                {{ number_format($row['total_checks']) }} ({{ number_format($row['successful_checks']) }}/{{ number_format($row['failed_checks']) }})
                            </td>
                            <td class="num">
                                {{ $row['average_response_time_ms'] !== null ? $row['average_response_time_ms'].' ms' : '—' }}
                            </td>
                            <td class="num">{{ $row['incident_count'] }}</td>
                            <td class="num">{{ $formatDuration($row['total_downtime_seconds']) }}</td>
                            <td>
                                @if($row['sla_status'] === 'achieved')
                                    <span class="badge badge-ok">Met</span>
                                @elseif($row['sla_status'] === 'missed')
                                    <span class="badge badge-error">Missed</span>
                                @else
                                    <span class="badge badge-neutral">No data</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if($report['monitors_truncated'])
                <p class="muted" style="font-size: 8px;">Display capped at {{ count($report['monitors']) }} monitors. Export CSV for full monitor listing.</p>
            @endif
        @endif
    @endif

    {{-- Incident Summary & History --}}
    <h2>Incident Summary &amp; History</h2>
    <p class="muted" style="margin: 0 0 6px 0;">
        Total incidents: <strong>{{ $report['incidents_summary']['total_incidents'] }}</strong> ·
        Total downtime: <strong>{{ $formatDuration($report['incidents_summary']['total_downtime_seconds']) }}</strong> ·
        Average outage: <strong>{{ $formatDuration($report['incidents_summary']['average_downtime_seconds']) }}</strong> ·
        Longest outage: <strong>{{ $formatDuration($report['incidents_summary']['longest_downtime_seconds']) }}</strong>
    </p>

    @if(count($report['incidents']) === 0)
        <p class="muted">No incidents occurred during the selected date range.</p>
    @else
        <table class="data-table">
            <thead>
                <tr>
                    <th>Monitor</th>
                    <th>Incident</th>
                    <th>Status</th>
                    <th>Started (UTC)</th>
                    <th>Resolved (UTC)</th>
                    <th class="num">Window Downtime</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report['incidents'] as $incident)
                    <tr>
                        <td>{{ $incident['monitor_name'] }}</td>
                        <td>{{ $incident['title'] }}</td>
                        <td>
                            @if($incident['is_ongoing'])
                                <span class="badge badge-error">Ongoing</span>
                            @else
                                <span class="badge badge-ok">Resolved</span>
                            @endif
                        </td>
                        <td>{{ $incident['started_at'] }}</td>
                        <td>{{ $incident['resolved_at'] ?? 'Ongoing' }}</td>
                        <td class="num">{{ $formatDuration($incident['window_downtime_seconds']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if($report['incidents_truncated'])
            <p class="muted" style="font-size: 8px;">Display capped at {{ count($report['incidents']) }} incidents. Export CSV for complete incident history.</p>
        @endif
    @endif

    @if(!empty($report['advanced_monitoring']))
        @php $adv = $report['advanced_monitoring']; @endphp
        <h2>Advanced Monitoring &amp; Performance Summary</h2>
        <table class="kpi-table">
            <tr>
                <td class="kpi-cell">
                    <div class="kpi-label">SSL Certificates</div>
                    <div class="kpi-value">{{ $adv['ssl']['valid'] }}/{{ $adv['ssl']['total'] }}</div>
                    <div class="kpi-sub">Expiring: {{ $adv['ssl']['expiring_soon'] }} · Expired: {{ $adv['ssl']['expired'] }}</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">Domains</div>
                    <div class="kpi-value">{{ $adv['domains']['active'] }}/{{ $adv['domains']['total'] }}</div>
                    <div class="kpi-sub">Expiring: {{ $adv['domains']['expiring_soon'] }} · Unknown: {{ $adv['domains']['unknown'] }}</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">DNS &amp; Content</div>
                    <div class="kpi-value">{{ $adv['dns']['changes_detected'] }} / {{ $adv['content']['failures'] }}</div>
                    <div class="kpi-sub">DNS drift · Content failures</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">Slow Monitors</div>
                    <div class="kpi-value">{{ $adv['slow_websites'] }}</div>
                    <div class="kpi-sub">Adv. incidents: {{ $adv['incidents_in_range'] }}</div>
                </td>
            </tr>
        </table>
    @endif
</body>
</html>
