<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Notification Delivery Configuration
    |--------------------------------------------------------------------------
    |
    | Controls the queue used for notification delivery jobs, retry defaults,
    | and the dashboard base URL embedded in alert emails.
    |
    */

    'queue' => env('NOTIFICATION_QUEUE', 'default'),

    'frontend_url' => rtrim((string) env('FRONTEND_URL', env('APP_URL', 'http://localhost:5173')), '/'),

    'default_max_retries' => (int) env('NOTIFICATION_MAX_RETRIES', 3),

    'default_backoff_seconds' => (int) env('NOTIFICATION_RETRY_BACKOFF', 30),

];
