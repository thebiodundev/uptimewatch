<?php

namespace App\Http\Controllers\Api\V1;

use App\Console\Commands\DispatchDueMonitorChecksCommand;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class HealthController extends Controller
{
    /**
     * Application liveness check (fast, minimal, zero external dependencies).
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'application' => (string) config('app.name', 'UptimeWatch'),
            'version' => (string) config('app.version', '1.0.0'),
        ]);
    }

    /**
     * Dependency readiness check (database, queue configuration, and scheduler heartbeat).
     * Never exposes credentials, environment variables, file paths, or raw exception messages.
     */
    public function ready(): JsonResponse
    {
        $databaseStatus = $this->checkDatabase();
        $queueCheck = $this->checkQueue($databaseStatus === 'ok');
        $schedulerCheck = $this->checkScheduler();

        $coreUnhealthy = $databaseStatus !== 'ok' || $queueCheck['status'] !== 'ok';
        $degraded = ! $coreUnhealthy && $schedulerCheck['status'] !== 'ok';

        $overallStatus = $coreUnhealthy
            ? 'unhealthy'
            : ($degraded ? 'degraded' : 'ok');

        $httpStatus = $coreUnhealthy
            ? Response::HTTP_SERVICE_UNAVAILABLE
            : Response::HTTP_OK;

        return response()->json([
            'status' => $overallStatus,
            'application' => (string) config('app.name', 'UptimeWatch'),
            'version' => (string) config('app.version', '1.0.0'),
            'checked_at' => now()->utc()->toISOString(),
            'checks' => [
                'application' => [
                    'status' => 'ok',
                ],
                'database' => [
                    'status' => $databaseStatus,
                ],
                'queue' => $queueCheck,
                'scheduler' => $schedulerCheck,
            ],
        ], $httpStatus);
    }

    private function checkDatabase(): string
    {
        try {
            DB::select('SELECT 1');

            return 'ok';
        } catch (\Throwable) {
            return 'unhealthy';
        }
    }

    /**
     * @return array{status: string, driver: string}
     */
    private function checkQueue(bool $databaseHealthy): array
    {
        $connection = (string) config('queue.default', 'database');
        $driver = (string) config("queue.connections.{$connection}.driver", $connection);

        if ($driver === 'database') {
            if (! $databaseHealthy) {
                return [
                    'status' => 'unhealthy',
                    'driver' => 'database',
                ];
            }

            try {
                $table = (string) config("queue.connections.{$connection}.table", 'jobs');
                $exists = Schema::hasTable($table);

                return [
                    'status' => $exists ? 'ok' : 'unhealthy',
                    'driver' => 'database',
                ];
            } catch (\Throwable) {
                return [
                    'status' => 'unhealthy',
                    'driver' => 'database',
                ];
            }
        }

        return [
            'status' => 'ok',
            'driver' => $driver,
        ];
    }

    /**
     * @return array{status: string, last_heartbeat_at: ?string}
     */
    private function checkScheduler(): array
    {
        try {
            $raw = Cache::get(DispatchDueMonitorChecksCommand::HEARTBEAT_CACHE_KEY);
        } catch (\Throwable) {
            return [
                'status' => 'unknown',
                'last_heartbeat_at' => null,
            ];
        }

        if (! is_string($raw) || trim($raw) === '') {
            return [
                'status' => 'not_started',
                'last_heartbeat_at' => null,
            ];
        }

        try {
            $lastBeat = CarbonImmutable::parse($raw)->utc();
        } catch (\Throwable) {
            return [
                'status' => 'unknown',
                'last_heartbeat_at' => null,
            ];
        }

        $staleThresholdSeconds = max(120, (int) config('monitoring.scheduler_heartbeat_stale_seconds', 180));
        $ageSeconds = $lastBeat->diffInSeconds(now()->utc(), false);

        return [
            'status' => $ageSeconds <= $staleThresholdSeconds ? 'ok' : 'stale',
            'last_heartbeat_at' => $lastBeat->toISOString(),
        ];
    }
}
