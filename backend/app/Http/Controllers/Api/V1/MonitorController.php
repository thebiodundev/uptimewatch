<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMonitorRequest;
use App\Http\Requests\Api\V1\UpdateMonitorRequest;
use App\Http\Resources\MonitorResource;
use App\Models\Monitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        $monitor = Monitor::query()->create($request->monitorAttributes());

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

        return response()->json([
            'message' => 'Monitor updated successfully.',
            'data' => MonitorResource::make($monitor->fresh())->resolve(),
        ]);
    }

    public function destroy(Monitor $monitor): JsonResponse
    {
        $monitor->delete();

        return response()->json([
            'message' => 'Monitor deleted successfully.',
        ]);
    }

    public function pause(Monitor $monitor): JsonResponse
    {
        if ($monitor->is_active) {
            $monitor->update(['is_active' => false]);
        }

        return response()->json([
            'message' => 'Monitor paused successfully.',
            'data' => MonitorResource::make($monitor->fresh())->resolve(),
        ]);
    }

    public function resume(Monitor $monitor): JsonResponse
    {
        if (! $monitor->is_active) {
            $monitor->update(['is_active' => true]);
        }

        return response()->json([
            'message' => 'Monitor resumed successfully.',
            'data' => MonitorResource::make($monitor->fresh())->resolve(),
        ]);
    }
}
