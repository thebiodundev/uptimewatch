<?php

namespace App\Jobs;

use App\Models\SslMonitor;
use App\Services\AdvancedMonitoring\SslMonitoringService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class CheckSslMonitorJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(public readonly int $sslMonitorId) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("ssl-check-{$this->sslMonitorId}"))
                ->dontRelease()
                ->expireAfter(90),
        ];
    }

    public function handle(SslMonitoringService $service): void
    {
        $monitor = SslMonitor::query()->find($this->sslMonitorId);
        if ($monitor === null || ! $monitor->is_active) {
            return;
        }

        $service->check($monitor);
    }
}
