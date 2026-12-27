<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Reporting & SLA Configuration
    |--------------------------------------------------------------------------
    */

    'default_sla_target' => (float) env('REPORT_DEFAULT_SLA_TARGET', 99.9),

    'sla_presets' => [99.0, 99.5, 99.9, 99.95, 99.99],

    'min_sla_target' => 50.0,

    'max_sla_target' => 99.999,

    'max_custom_range_days' => (int) env('REPORT_MAX_CUSTOM_RANGE_DAYS', 366),

    'display_timezone' => (string) env('REPORT_TIMEZONE', env('APP_TIMEZONE', 'UTC')),

    'cache_ttl_seconds' => (int) env('REPORT_CACHE_TTL_SECONDS', 60),

    'p95_min_samples' => 5,

    'p99_min_samples' => 20,

    'exports' => [
        'max_csv_rows' => (int) env('REPORT_MAX_CSV_ROWS', 100000),
        'max_pdf_monitors' => (int) env('REPORT_MAX_PDF_MONITORS', 100),
        'max_pdf_incidents' => (int) env('REPORT_MAX_PDF_INCIDENTS', 100),
        'max_pdf_trend_points' => (int) env('REPORT_MAX_PDF_TREND_POINTS', 120),
    ],
];
