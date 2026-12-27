<?php

namespace App\Jobs;

use App\Models\DomainMonitor;
use App\Services\AdvancedMonitoring\DomainMonitoringService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class CheckDomainMonitorJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(
        public readonly int $domainMonitorId,
        public readonly bool $bypassCache = false,
    ) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("domain-check-{$this->domainMonitorId}"))
                ->dontRelease()
                ->expireAfter(90),
        ];
    }

    public function handle(DomainMonitoringService $service): void
    {
        $monitor = DomainMonitor::query()->find($this->domainMonitorId);
        if ($monitor === null || ! $monitor->is_active) {
            return;
        }

        $service->check($monitor, $this->bypassCache);
    }
}
