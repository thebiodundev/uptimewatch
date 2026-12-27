<?php

use App\Http\Controllers\Api\V1\AccountSecurityController;
use App\Http\Controllers\Api\V1\AdvancedMonitoringController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardOverviewController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\HeartbeatMonitorController;
use App\Http\Controllers\Api\V1\IncidentController;
use App\Http\Controllers\Api\V1\MaintenanceWindowController;
use App\Http\Controllers\Api\V1\MonitorController;
use App\Http\Controllers\Api\V1\MonitorHistoryController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PublicHeartbeatController;
use App\Http\Controllers\Api\V1\PublicStatusPageController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\StatusPageController;
use App\Http\Controllers\Api\V1\StatusPageStructureController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.v1.health');
Route::get('/health/ready', [HealthController::class, 'ready'])
    ->middleware('throttle:public-status')
    ->name('api.v1.health.ready');

// Public, token-authenticated external heartbeat ingestion endpoint
Route::post('/heartbeat/{token}', [PublicHeartbeatController::class, 'ping'])
    ->middleware('throttle:heartbeat-ping')
    ->where('token', '[A-Za-z0-9_-]{8,128}')
    ->name('api.v1.heartbeat.ping');

// Unauthenticated, read-only public status page endpoints (rate-limited)
Route::prefix('public/status-pages')
    ->middleware('throttle:public-status')
    ->name('api.v1.public.status-pages.')
    ->group(function (): void {
        Route::get('/{slug}', [PublicStatusPageController::class, 'show'])->name('show');
        Route::get('/{slug}/history', [PublicStatusPageController::class, 'history'])->name('history');
        Route::get('/{slug}/incidents', [PublicStatusPageController::class, 'incidents'])->name('incidents');
        Route::get('/{slug}/maintenance', [PublicStatusPageController::class, 'maintenance'])->name('maintenance');
        Route::get('/{slug}/logo', [PublicStatusPageController::class, 'logo'])->name('logo');
    });

Route::prefix('auth')->name('api.v1.auth.')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');
    Route::post('/mfa/verify', [AuthController::class, 'verifyMfa'])
        ->middleware('throttle:mfa-verify')
        ->name('mfa.verify');
    Route::post('/mfa/recovery', [AuthController::class, 'verifyRecoveryCode'])
        ->middleware('throttle:mfa-verify')
        ->name('mfa.recovery');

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

    Route::prefix('heartbeats')->name('api.v1.heartbeats.')->group(function (): void {
        Route::get('/', [HeartbeatMonitorController::class, 'index'])->name('index');
        Route::post('/', [HeartbeatMonitorController::class, 'store'])->name('store');
        Route::get('/{heartbeatMonitor}', [HeartbeatMonitorController::class, 'show'])
            ->whereNumber('heartbeatMonitor')
            ->name('show');
        Route::put('/{heartbeatMonitor}', [HeartbeatMonitorController::class, 'update'])
            ->whereNumber('heartbeatMonitor')
            ->name('update');
        Route::delete('/{heartbeatMonitor}', [HeartbeatMonitorController::class, 'destroy'])
            ->whereNumber('heartbeatMonitor')
            ->name('destroy');
        Route::patch('/{heartbeatMonitor}/pause', [HeartbeatMonitorController::class, 'pause'])
            ->whereNumber('heartbeatMonitor')
            ->name('pause');
        Route::patch('/{heartbeatMonitor}/resume', [HeartbeatMonitorController::class, 'resume'])
            ->whereNumber('heartbeatMonitor')
            ->name('resume');
        Route::post('/{heartbeatMonitor}/regenerate-token', [HeartbeatMonitorController::class, 'regenerateToken'])
            ->whereNumber('heartbeatMonitor')
            ->name('regenerate-token');
        Route::get('/{heartbeatMonitor}/events', [HeartbeatMonitorController::class, 'events'])
            ->whereNumber('heartbeatMonitor')
            ->name('events');
        Route::get('/{heartbeatMonitor}/incidents', [HeartbeatMonitorController::class, 'incidents'])
            ->whereNumber('heartbeatMonitor')
            ->name('incidents');
    });

    Route::prefix('incidents')->name('api.v1.incidents.')->group(function (): void {
        Route::get('/', [IncidentController::class, 'index'])->name('index');
        Route::post('/', [IncidentController::class, 'store'])->name('store');
        Route::get('/{incident}', [IncidentController::class, 'show'])->whereNumber('incident')->name('show');
        Route::put('/{incident}/public', [IncidentController::class, 'updatePublic'])
            ->whereNumber('incident')
            ->name('public.update');
        Route::post('/{incident}/updates', [IncidentController::class, 'storeUpdate'])
            ->whereNumber('incident')
            ->name('updates.store');
        Route::patch('/{incident}/resolve', [IncidentController::class, 'resolve'])
            ->whereNumber('incident')
            ->name('resolve');
    });

    Route::prefix('status-pages')->name('api.v1.status-pages.')->group(function (): void {
        Route::get('/', [StatusPageController::class, 'index'])->name('index');
        Route::post('/', [StatusPageController::class, 'store'])->name('store');
        Route::get('/{statusPage}', [StatusPageController::class, 'show'])
            ->whereNumber('statusPage')
            ->name('show');
        Route::put('/{statusPage}', [StatusPageController::class, 'update'])
            ->whereNumber('statusPage')
            ->name('update');
        Route::delete('/{statusPage}', [StatusPageController::class, 'destroy'])
            ->whereNumber('statusPage')
            ->name('destroy');
        Route::patch('/{statusPage}/publish', [StatusPageController::class, 'publish'])
            ->whereNumber('statusPage')
            ->name('publish');
        Route::patch('/{statusPage}/unpublish', [StatusPageController::class, 'unpublish'])
            ->whereNumber('statusPage')
            ->name('unpublish');
        Route::post('/{statusPage}/logo', [StatusPageController::class, 'uploadLogo'])
            ->whereNumber('statusPage')
            ->name('logo.upload');
        Route::delete('/{statusPage}/logo', [StatusPageController::class, 'deleteLogo'])
            ->whereNumber('statusPage')
            ->name('logo.delete');
        Route::get('/{statusPage}/logo', [StatusPageController::class, 'logo'])
            ->whereNumber('statusPage')
            ->name('logo.show');
        Route::get('/{statusPage}/preview', [StatusPageController::class, 'preview'])
            ->whereNumber('statusPage')
            ->name('preview');

        Route::post('/{statusPage}/groups', [StatusPageStructureController::class, 'storeGroup'])
            ->whereNumber('statusPage')
            ->name('groups.store');
        Route::put('/{statusPage}/groups/{group}', [StatusPageStructureController::class, 'updateGroup'])
            ->whereNumber(['statusPage', 'group'])
            ->name('groups.update');
        Route::delete('/{statusPage}/groups/{group}', [StatusPageStructureController::class, 'destroyGroup'])
            ->whereNumber(['statusPage', 'group'])
            ->name('groups.destroy');
        Route::post('/{statusPage}/groups/{group}/services', [StatusPageStructureController::class, 'storeService'])
            ->whereNumber(['statusPage', 'group'])
            ->name('services.store');
        Route::put('/{statusPage}/services/{service}', [StatusPageStructureController::class, 'updateService'])
            ->whereNumber(['statusPage', 'service'])
            ->name('services.update');
        Route::delete('/{statusPage}/services/{service}', [StatusPageStructureController::class, 'destroyService'])
            ->whereNumber(['statusPage', 'service'])
            ->name('services.destroy');

        Route::get('/{statusPage}/maintenance', [MaintenanceWindowController::class, 'index'])
            ->whereNumber('statusPage')
            ->name('maintenance.index');
        Route::post('/{statusPage}/maintenance', [MaintenanceWindowController::class, 'store'])
            ->whereNumber('statusPage')
            ->name('maintenance.store');
        Route::put('/{statusPage}/maintenance/{maintenance}', [MaintenanceWindowController::class, 'update'])
            ->whereNumber(['statusPage', 'maintenance'])
            ->name('maintenance.update');
        Route::patch('/{statusPage}/maintenance/{maintenance}/complete', [MaintenanceWindowController::class, 'complete'])
            ->whereNumber(['statusPage', 'maintenance'])
            ->name('maintenance.complete');
        Route::patch('/{statusPage}/maintenance/{maintenance}/cancel', [MaintenanceWindowController::class, 'cancel'])
            ->whereNumber(['statusPage', 'maintenance'])
            ->name('maintenance.cancel');
        Route::delete('/{statusPage}/maintenance/{maintenance}', [MaintenanceWindowController::class, 'destroy'])
            ->whereNumber(['statusPage', 'maintenance'])
            ->name('maintenance.destroy');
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

    Route::prefix('security')->name('api.v1.security.')->group(function (): void {
        Route::get('/mfa', [AccountSecurityController::class, 'mfaStatus'])->name('mfa.status');
        Route::post('/mfa/setup', [AccountSecurityController::class, 'startMfaSetup'])->name('mfa.setup');
        Route::delete('/mfa/setup', [AccountSecurityController::class, 'cancelMfaSetup'])->name('mfa.cancel');
        Route::post('/mfa/confirm', [AccountSecurityController::class, 'confirmMfaSetup'])
            ->middleware('throttle:mfa-verify')
            ->name('mfa.confirm');
        Route::post('/mfa/recovery-codes/regenerate', [AccountSecurityController::class, 'regenerateRecoveryCodes'])
            ->middleware('throttle:mfa-verify')
            ->name('mfa.recovery-codes.regenerate');
        Route::post('/mfa/disable', [AccountSecurityController::class, 'disableMfa'])
            ->middleware('throttle:mfa-verify')
            ->name('mfa.disable');

        Route::get('/sessions', [AccountSecurityController::class, 'sessions'])->name('sessions.index');
        Route::delete('/sessions/{sessionId}', [AccountSecurityController::class, 'revokeSession'])
            ->where('sessionId', '[A-Za-z0-9_-]{8,128}')
            ->name('sessions.destroy');
        Route::post('/sessions/revoke-others', [AccountSecurityController::class, 'revokeOtherSessions'])
            ->name('sessions.revoke-others');
        Route::post('/sessions/revoke-all', [AccountSecurityController::class, 'revokeAllSessions'])
            ->name('sessions.revoke-all');

        Route::get('/activity', [AccountSecurityController::class, 'activity'])->name('activity.index');
        Route::put('/password', [AccountSecurityController::class, 'changePassword'])
            ->middleware('throttle:login')
            ->name('password.update');
        Route::get('/notifications', [AccountSecurityController::class, 'securityNotifications'])
            ->name('notifications.show');
        Route::put('/notifications', [AccountSecurityController::class, 'updateSecurityNotifications'])
            ->name('notifications.update');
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

    Route::prefix('advanced-monitoring')->name('api.v1.advanced.')->group(function (): void {
        Route::get('/overview', [AdvancedMonitoringController::class, 'overview'])->name('overview');
        Route::get('/alert-policies', [AdvancedMonitoringController::class, 'alertPolicies'])->name('alert-policies.show');
        Route::put('/alert-policies', [AdvancedMonitoringController::class, 'updateAlertPolicies'])->name('alert-policies.update');

        Route::prefix('ssl')->name('ssl.')->group(function (): void {
            Route::get('/', [AdvancedMonitoringController::class, 'sslIndex'])->name('index');
            Route::post('/', [AdvancedMonitoringController::class, 'sslStore'])->name('store');
            Route::put('/{sslMonitor}', [AdvancedMonitoringController::class, 'sslUpdate'])->whereNumber('sslMonitor')->name('update');
            Route::delete('/{sslMonitor}', [AdvancedMonitoringController::class, 'sslDestroy'])->whereNumber('sslMonitor')->name('destroy');
            Route::post('/{sslMonitor}/check-now', [AdvancedMonitoringController::class, 'sslCheckNow'])->whereNumber('sslMonitor')->name('check-now');
            Route::get('/{sslMonitor}/history', [AdvancedMonitoringController::class, 'sslHistory'])->whereNumber('sslMonitor')->name('history');
        });

        Route::prefix('domains')->name('domains.')->group(function (): void {
            Route::get('/', [AdvancedMonitoringController::class, 'domainIndex'])->name('index');
            Route::post('/', [AdvancedMonitoringController::class, 'domainStore'])->name('store');
            Route::put('/{domainMonitor}', [AdvancedMonitoringController::class, 'domainUpdate'])->whereNumber('domainMonitor')->name('update');
            Route::delete('/{domainMonitor}', [AdvancedMonitoringController::class, 'domainDestroy'])->whereNumber('domainMonitor')->name('destroy');
            Route::post('/{domainMonitor}/refresh', [AdvancedMonitoringController::class, 'domainRefresh'])->whereNumber('domainMonitor')->name('refresh');
            Route::get('/{domainMonitor}/history', [AdvancedMonitoringController::class, 'domainHistory'])->whereNumber('domainMonitor')->name('history');
        });

        Route::prefix('dns')->name('dns.')->group(function (): void {
            Route::get('/', [AdvancedMonitoringController::class, 'dnsIndex'])->name('index');
            Route::post('/', [AdvancedMonitoringController::class, 'dnsStore'])->name('store');
            Route::put('/{dnsMonitor}', [AdvancedMonitoringController::class, 'dnsUpdate'])->whereNumber('dnsMonitor')->name('update');
            Route::delete('/{dnsMonitor}', [AdvancedMonitoringController::class, 'dnsDestroy'])->whereNumber('dnsMonitor')->name('destroy');
            Route::post('/{dnsMonitor}/check-now', [AdvancedMonitoringController::class, 'dnsCheckNow'])->whereNumber('dnsMonitor')->name('check-now');
            Route::post('/{dnsMonitor}/acknowledge', [AdvancedMonitoringController::class, 'dnsAcknowledge'])->whereNumber('dnsMonitor')->name('acknowledge');
            Route::get('/{dnsMonitor}/history', [AdvancedMonitoringController::class, 'dnsHistory'])->whereNumber('dnsMonitor')->name('history');
        });

        Route::prefix('performance')->name('performance.')->group(function (): void {
            Route::get('/', [AdvancedMonitoringController::class, 'performanceOverview'])->name('overview');
            Route::put('/monitors/{monitor}/thresholds', [AdvancedMonitoringController::class, 'updatePerformanceThresholds'])
                ->whereNumber('monitor')
                ->name('thresholds.update');
        });

        Route::prefix('content')->name('content.')->group(function (): void {
            Route::get('/', [AdvancedMonitoringController::class, 'contentIndex'])->name('index');
            Route::post('/', [AdvancedMonitoringController::class, 'contentStore'])->name('store');
            Route::put('/{contentMonitor}', [AdvancedMonitoringController::class, 'contentUpdate'])->whereNumber('contentMonitor')->name('update');
            Route::delete('/{contentMonitor}', [AdvancedMonitoringController::class, 'contentDestroy'])->whereNumber('contentMonitor')->name('destroy');
            Route::post('/{contentMonitor}/check-now', [AdvancedMonitoringController::class, 'contentCheckNow'])->whereNumber('contentMonitor')->name('check-now');
            Route::get('/{contentMonitor}/history', [AdvancedMonitoringController::class, 'contentHistory'])->whereNumber('contentMonitor')->name('history');
        });
    });
});
