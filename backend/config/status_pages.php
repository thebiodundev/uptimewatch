<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Public Status Pages Configuration
    |--------------------------------------------------------------------------
    */

    'degraded_response_time_ms' => (int) env('STATUS_PAGE_DEGRADED_THRESHOLD_MS', 2000),

    'cache_ttl_seconds' => (int) env('STATUS_PAGE_CACHE_TTL_SECONDS', 30),

    'public_rate_limit_per_minute' => (int) env('STATUS_PAGE_PUBLIC_RATE_LIMIT', 60),

    'reserved_slugs' => [
        'new',
        'create',
        'edit',
        'admin',
        'api',
        'login',
        'logout',
        'dashboard',
        'monitors',
        'incidents',
        'reports',
        'notifications',
        'settings',
        'status',
        'status-pages',
        'health',
    ],
];
