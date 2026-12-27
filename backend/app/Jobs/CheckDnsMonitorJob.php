<?php

namespace App\Jobs;

use App\Models\DnsMonitor;
use App\Services\AdvancedMonitoring\DnsMonitoringService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class CheckDnsMonitorJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(public readonly int $dnsMonitorId) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("dns-check-{$this->dnsMonitorId}"))
                ->dontRelease()
                ->expireAfter(90),
        ];
    }

    public function handle(DnsMonitoringService $service): void
    {
        $monitor = DnsMonitor::query()->find($this->dnsMonitorId);
        if ($monitor === null || ! $monitor->is_active) {
            return;
        }

        $service->check($monitor);
    }
}
