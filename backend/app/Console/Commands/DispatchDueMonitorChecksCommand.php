<?php

namespace App\Console\Commands;

use App\Services\Monitoring\MonitorSchedulerService;
use Illuminate\Console\Command;

class DispatchDueMonitorChecksCommand extends Command
{
    protected $signature = 'uptimewatch:dispatch-checks';

    protected $description = 'Find due active website monitors and dispatch queued monitoring jobs';

    public function handle(MonitorSchedulerService $scheduler): int
    {
        $dispatched = $scheduler->dispatchDueMonitors();

        $this->info("Dispatched {$dispatched} monitor check ".($dispatched === 1 ? 'job' : 'jobs').'.');

        return self::SUCCESS;
    }
}
