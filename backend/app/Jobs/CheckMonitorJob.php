<?php

namespace App\Jobs;

use App\Models\Monitor;
use App\Services\Monitoring\MonitorCheckService;
use App\Services\Notifications\SecretRedactor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class CheckMonitorJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10];

    public function __construct(
        public readonly int $monitorId,
    ) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("monitor-check-{$this->monitorId}"))
                ->dontRelease()
                ->expireAfter(90),
        ];
    }

    public function handle(MonitorCheckService $checkService): void
    {
        $checkService->execute($this->monitorId);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('CheckMonitorJob failed permanently.', [
            'monitor_id' => $this->monitorId,
            'exception' => $exception::class,
            'message' => SecretRedactor::sanitize($exception->getMessage()),
        ]);

        Monitor::query()
            ->whereKey($this->monitorId)
            ->update(['check_dispatched_at' => null]);
    }
}
