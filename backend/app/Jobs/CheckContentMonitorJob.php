<?php

namespace App\Jobs;

use App\Models\ContentMonitor;
use App\Services\AdvancedMonitoring\ContentMonitoringService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class CheckContentMonitorJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 45;

    public function __construct(public readonly int $contentMonitorId) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("content-check-{$this->contentMonitorId}"))
                ->dontRelease()
                ->expireAfter(120),
        ];
    }

    public function handle(ContentMonitoringService $service): void
    {
        $monitor = ContentMonitor::query()->find($this->contentMonitorId);
        if ($monitor === null || ! $monitor->is_active) {
            return;
        }

        $service->check($monitor);
    }
}
