<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Monitor Validation & Defaults
    |--------------------------------------------------------------------------
    |
    | Controls DNS resolution during monitor URL validation and default
    | configuration bounds for website monitors.
    |
    */

    'resolve_dns' => (bool) env('MONITOR_VALIDATE_DNS', true),

    'allowed_ports' => [80, 443],

];
