<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardOverviewController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\IncidentController;
use App\Http\Controllers\Api\V1\MonitorController;
use App\Http\Controllers\Api\V1\MonitorHistoryController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ReportController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.v1.health');

Route::prefix('auth')->name('api.v1.auth.')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me');
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/dashboard/overview', DashboardOverviewController::class)
        ->name('api.v1.dashboard.overview');

    Route::get('/checks', [MonitorHistoryController::class, 'allChecks'])
        ->name('api.v1.checks.index');

    Route::prefix('monitors')->name('api.v1.monitors.')->group(function (): void {
        Route::get('/', [MonitorController::class, 'index'])->name('index');
        Route::post('/', [MonitorController::class, 'store'])->name('store');
        Route::get('/{monitor}', [MonitorController::class, 'show'])->whereNumber('monitor')->name('show');
        Route::put('/{monitor}', [MonitorController::class, 'update'])->whereNumber('monitor')->name('update');
        Route::delete('/{monitor}', [MonitorController::class, 'destroy'])->whereNumber('monitor')->name('destroy');
        Route::patch('/{monitor}/pause', [MonitorController::class, 'pause'])->whereNumber('monitor')->name('pause');
        Route::patch('/{monitor}/resume', [MonitorController::class, 'resume'])->whereNumber('monitor')->name('resume');
        Route::post('/{monitor}/check-now', [MonitorController::class, 'checkNow'])
            ->whereNumber('monitor')
            ->middleware('throttle:monitor-check-now')
            ->name('check-now');
        Route::get('/{monitor}/checks', [MonitorHistoryController::class, 'checks'])
            ->whereNumber('monitor')
            ->name('checks');
        Route::get('/{monitor}/incidents', [MonitorHistoryController::class, 'incidents'])
            ->whereNumber('monitor')
            ->name('incidents');
    });

    Route::prefix('incidents')->name('api.v1.incidents.')->group(function (): void {
        Route::get('/', [IncidentController::class, 'index'])->name('index');
        Route::get('/{incident}', [IncidentController::class, 'show'])->whereNumber('incident')->name('show');
    });

    Route::prefix('notifications')->name('api.v1.notifications.')->group(function (): void {
        Route::get('/settings', [NotificationController::class, 'settings'])->name('settings.show');
        Route::put('/settings', [NotificationController::class, 'updateSettings'])->name('settings.update');
        Route::post('/test/email', [NotificationController::class, 'testEmail'])
            ->middleware('throttle:notification-test')
            ->name('test.email');
        Route::post('/test/telegram', [NotificationController::class, 'testTelegram'])
            ->middleware('throttle:notification-test')
            ->name('test.telegram');
        Route::get('/logs', [NotificationController::class, 'logs'])->name('logs.index');
        Route::get('/logs/{log}', [NotificationController::class, 'showLog'])
            ->whereNumber('log')
            ->name('logs.show');
    });

    Route::prefix('reports')->name('api.v1.reports.')->group(function (): void {
        Route::get('/overview', [ReportController::class, 'overview'])->name('overview');
        Route::get('/uptime', [ReportController::class, 'uptime'])->name('uptime');
        Route::get('/response-times', [ReportController::class, 'responseTimes'])->name('response-times');
        Route::get('/incidents', [ReportController::class, 'incidents'])->name('incidents');
        Route::get('/monitors/{monitor}', [ReportController::class, 'monitorDetail'])
            ->whereNumber('monitor')
            ->name('monitors.show');
        Route::get('/sla', [ReportController::class, 'sla'])->name('sla.show');
        Route::put('/sla', [ReportController::class, 'updateGlobalSla'])->name('sla.update');
        Route::get('/availability-trends', [ReportController::class, 'availabilityTrends'])
            ->name('availability-trends');
        Route::get('/export/pdf', [ReportController::class, 'exportPdf'])->name('export.pdf');
        Route::get('/export/csv', [ReportController::class, 'exportCsv'])->name('export.csv');
    });
});
