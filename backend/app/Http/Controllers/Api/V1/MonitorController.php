<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMonitorRequest;
use App\Http\Requests\Api\V1\UpdateMonitorRequest;
use App\Http\Resources\MonitorResource;
use App\Jobs\CheckMonitorJob;
use App\Models\Monitor;
use App\Services\Notifications\SecretRedactor;
use App\Services\Reports\ReportCacheVersion;
use App\Services\StatusPages\StatusPageCacheVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class MonitorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');
        $perPage = max(1, min(50, (int) $request->query('per_page', 10)));

        $query = Monitor::query()->latest('id');

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $query->where(function ($subQuery) use ($escaped): void {
                $subQuery
                    ->where('name', 'like', "%{$escaped}%")
                    ->orWhere('url', 'like', "%{$escaped}%");
            });
        }

        if ($status === 'active') {
            $query->active();
        } elseif ($status === 'paused') {
            $query->paused();
        }

        $paginator = $query->paginate($perPage);

        $activeCount = Monitor::query()->active()->count();
        $pausedCount = Monitor::query()->paused()->count();

        return response()->json([
            'data' => MonitorResource::collection($paginator->items())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'total_monitors' => $activeCount + $pausedCount,
                'active_monitors' => $activeCount,
                'paused_monitors' => $pausedCount,
            ],
        ]);
    }

    public function store(StoreMonitorRequest $request): JsonResponse
    {
        $attributes = array_merge($request->monitorAttributes(), [
            'current_status' => Monitor::STATUS_UNKNOWN,
            'next_check_at' => now(),
            'consecutive_failures' => 0,
        ]);

        $monitor = Monitor::query()->create($attributes);
        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Monitor created successfully.',
            'data' => MonitorResource::make($monitor)->resolve(),
        ], Response::HTTP_CREATED);
    }

    public function show(Monitor $monitor): JsonResponse
    {
        return response()->json([
            'data' => MonitorResource::make($monitor)->resolve(),
        ]);
    }

    public function update(UpdateMonitorRequest $request, Monitor $monitor): JsonResponse
    {
        $monitor->update($request->monitorAttributes());
        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Monitor updated successfully.',
            'data' => MonitorResource::make($monitor->fresh())->resolve(),
        ]);
    }

    public function destroy(Monitor $monitor): JsonResponse
    {
        $monitor->update([
            'next_check_at' => null,
            'check_dispatched_at' => null,
        ]);
        $monitor->delete();
        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Monitor deleted successfully.',
        ]);
    }

    public function pause(Monitor $monitor): JsonResponse
    {
        $monitor->update([
            'is_active' => false,
            'next_check_at' => null,
            'check_dispatched_at' => null,
        ]);
        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Monitor paused successfully.',
            'data' => MonitorResource::make($monitor->fresh())->resolve(),
        ]);
    }

    public function resume(Monitor $monitor): JsonResponse
    {
        $monitor->update([
            'is_active' => true,
            'next_check_at' => now(),
            'check_dispatched_at' => null,
        ]);
        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Monitor resumed successfully.',
            'data' => MonitorResource::make($monitor->fresh())->resolve(),
        ]);
    }

    public function checkNow(Monitor $monitor): JsonResponse
    {
        if (! $monitor->is_active) {
            return response()->json([
                'message' => 'Cannot run a manual check on a paused monitor. Resume the monitor first.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $queuedAt = now();
        $staleSeconds = max(30, min(90, (int) config('monitoring.stale_dispatch_seconds', 120)));

        $claimed = DB::transaction(function () use ($monitor, $queuedAt, $staleSeconds): string {
            $locked = Monitor::query()->whereKey($monitor->id)->lockForUpdate()->first();

            if ($locked === null) {
                return 'missing';
            }

            if (! $locked->is_active) {
                return 'paused';
            }

            if (
                $locked->check_dispatched_at !== null
                && $locked->check_dispatched_at->greaterThan($queuedAt->copy()->subSeconds($staleSeconds))
            ) {
                return 'in_progress';
            }

            $locked->update([
                'check_dispatched_at' => $queuedAt,
            ]);

            return 'claimed';
        });

        if ($claimed === 'missing') {
            return response()->json([
                'message' => 'Resource not found.',
            ], Response::HTTP_NOT_FOUND);
        }

        if ($claimed === 'paused') {
            return response()->json([
                'message' => 'Cannot run a manual check on a paused monitor. Resume the monitor first.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($claimed === 'in_progress') {
            return response()->json([
                'message' => 'A check for this monitor is already queued or in progress.',
            ], Response::HTTP_CONFLICT);
        }

        try {
            CheckMonitorJob::dispatch($monitor->id)
                ->onQueue((string) config('monitoring.queue', 'default'));
        } catch (\Throwable $exception) {
            Log::error('Failed to dispatch manual monitor check.', [
                'monitor_id' => $monitor->id,
                'exception' => $exception::class,
                'message' => SecretRedactor::sanitize($exception->getMessage()),
            ]);

            Monitor::query()
                ->whereKey($monitor->id)
                ->update(['check_dispatched_at' => null]);

            return response()->json([
                'message' => 'Unable to queue the monitor check right now. Please try again.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json([
            'message' => 'Monitor check has been queued.',
            'status' => 'queued',
            'monitor_id' => $monitor->id,
            'queued_at' => $queuedAt->toISOString(),
        ], Response::HTTP_ACCEPTED);
    }
}
