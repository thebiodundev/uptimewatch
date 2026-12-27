<?php

namespace App\Console\Commands;

use App\Jobs\CheckContentMonitorJob;
use App\Jobs\CheckDnsMonitorJob;
use App\Jobs\CheckDomainMonitorJob;
use App\Jobs\CheckSslMonitorJob;
use App\Models\ContentMonitor;
use App\Models\DnsMonitor;
use App\Models\DomainMonitor;
use App\Models\SslMonitor;
use Illuminate\Console\Command;

class DispatchDueAdvancedChecksCommand extends Command
{
    protected $signature = 'uptimewatch:dispatch-advanced-checks';

    protected $description = 'Dispatch queued SSL, Domain, DNS, and Content monitoring checks that are due.';

    public function handle(): int
    {
        $now = now()->utc();
        $queue = (string) config('monitoring.queue', 'default');
        $dispatched = 0;

        SslMonitor::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('next_check_at')->orWhere('next_check_at', '<=', $now))
            ->limit(100)
            ->each(function (SslMonitor $monitor) use ($now, $queue, &$dispatched): void {
                $monitor->update(['next_check_at' => $now->copy()->addMinutes($monitor->check_interval_minutes)]);
                CheckSslMonitorJob::dispatch($monitor->id)->onQueue($queue);
                $dispatched++;
            });

        DomainMonitor::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('next_check_at')->orWhere('next_check_at', '<=', $now))
            ->limit(100)
            ->each(function (DomainMonitor $monitor) use ($now, $queue, &$dispatched): void {
                $monitor->update(['next_check_at' => $now->copy()->addMinutes($monitor->check_interval_minutes)]);
                CheckDomainMonitorJob::dispatch($monitor->id)->onQueue($queue);
                $dispatched++;
            });

        DnsMonitor::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('next_check_at')->orWhere('next_check_at', '<=', $now))
            ->limit(100)
            ->each(function (DnsMonitor $monitor) use ($now, $queue, &$dispatched): void {
                $monitor->update(['next_check_at' => $now->copy()->addMinutes($monitor->check_interval_minutes)]);
                CheckDnsMonitorJob::dispatch($monitor->id)->onQueue($queue);
                $dispatched++;
            });

        ContentMonitor::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('next_check_at')->orWhere('next_check_at', '<=', $now))
            ->limit(100)
            ->each(function (ContentMonitor $monitor) use ($now, $queue, &$dispatched): void {
                $monitor->update(['next_check_at' => $now->copy()->addMinutes($monitor->check_interval_minutes)]);
                CheckContentMonitorJob::dispatch($monitor->id)->onQueue($queue);
                $dispatched++;
            });

        $this->info("Dispatched {$dispatched} due advanced monitoring check(s).");

        return self::SUCCESS;
    }
}
