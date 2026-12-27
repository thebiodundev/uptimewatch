<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MonitorController;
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

Route::middleware('auth:sanctum')->prefix('monitors')->name('api.v1.monitors.')->group(function (): void {
    Route::get('/', [MonitorController::class, 'index'])->name('index');
    Route::post('/', [MonitorController::class, 'store'])->name('store');
    Route::get('/{monitor}', [MonitorController::class, 'show'])->whereNumber('monitor')->name('show');
    Route::put('/{monitor}', [MonitorController::class, 'update'])->whereNumber('monitor')->name('update');
    Route::delete('/{monitor}', [MonitorController::class, 'destroy'])->whereNumber('monitor')->name('destroy');
    Route::patch('/{monitor}/pause', [MonitorController::class, 'pause'])->whereNumber('monitor')->name('pause');
    Route::patch('/{monitor}/resume', [MonitorController::class, 'resume'])->whereNumber('monitor')->name('resume');
});
