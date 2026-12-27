<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('uptimewatch:dispatch-checks')
    ->everyMinute()
    ->withoutOverlapping(2);

Schedule::command('uptimewatch:check-heartbeats')
    ->everyMinute()
    ->withoutOverlapping(2);

Schedule::command('uptimewatch:dispatch-advanced-checks')
    ->everyMinute()
    ->withoutOverlapping(2);
