<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Monitor Validation & Engine Defaults
    |--------------------------------------------------------------------------
    |
    | Controls DNS resolution during monitor URL validation, SSRF-safe HTTP
    | probing caps, queue routing, and incident failure thresholds.
    |
    */

    'resolve_dns' => (bool) env('MONITOR_VALIDATE_DNS', true),

    'allowed_ports' => [80, 443],

    'queue' => env('MONITOR_QUEUE', 'default'),

    'max_timeout_seconds' => (int) env('MONITOR_MAX_TIMEOUT', 30),

    'connect_timeout_seconds' => (int) env('MONITOR_CONNECT_TIMEOUT', 10),

    'max_response_bytes' => 1024,

    'max_header_bytes' => 16384,

    'stale_dispatch_seconds' => 120,

    'failure_threshold' => 2,

    'user_agent' => env('MONITOR_USER_AGENT', 'UptimeWatch/1.0 (+self-hosted-uptime-monitor)'),

];
