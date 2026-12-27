<?php

namespace App\Console\Commands;

use App\Services\Monitoring\MonitorSchedulerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DispatchDueMonitorChecksCommand extends Command
{
    public const HEARTBEAT_CACHE_KEY = 'uptimewatch:scheduler:last_heartbeat';

    protected $signature = 'uptimewatch:dispatch-checks';

    protected $description = 'Find due active website monitors and dispatch queued monitoring jobs';

    public function handle(MonitorSchedulerService $scheduler): int
    {
        Cache::forever(self::HEARTBEAT_CACHE_KEY, now()->utc()->toISOString());

        $dispatched = $scheduler->dispatchDueMonitors();

        $this->info("Dispatched {$dispatched} monitor check ".($dispatched === 1 ? 'job' : 'jobs').'.');

        return self::SUCCESS;
    }
}
