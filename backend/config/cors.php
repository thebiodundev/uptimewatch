<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Configured for Laravel Sanctum SPA cookie-based authentication.
    | Credentials are allowed only for explicitly configured frontend origins.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_unique(array_filter(array_merge(
        array_map(
            static fn (string $origin): string => trim($origin),
            explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173,http://127.0.0.1:5173')),
        ),
        array_map(
            static fn (string $host): string => str_starts_with($host, 'http') ? $host : "https://{$host}",
            array_filter([
                env('VERCEL_URL'),
                env('VERCEL_BRANCH_URL'),
                env('VERCEL_PROJECT_PRODUCTION_URL'),
            ]),
        ),
    )))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['Content-Disposition'],

    'max_age' => 0,

    'supports_credentials' => true,

];
