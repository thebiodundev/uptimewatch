<?php

namespace App\Console\Commands;

use App\Services\Heartbeats\HeartbeatEvaluationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class CheckOverdueHeartbeatsCommand extends Command
{
    protected $signature = 'uptimewatch:check-heartbeats';

    protected $description = 'Detect overdue active heartbeat monitors, open incidents, and enqueue alerts';

    public function handle(HeartbeatEvaluationService $evaluator): int
    {
        Cache::forever(DispatchDueMonitorChecksCommand::HEARTBEAT_CACHE_KEY, now()->utc()->toISOString());

        $opened = $evaluator->evaluateOverdueHeartbeats();

        $this->info("Opened {$opened} missed heartbeat ".($opened === 1 ? 'incident' : 'incidents').'.');

        return self::SUCCESS;
    }
}
