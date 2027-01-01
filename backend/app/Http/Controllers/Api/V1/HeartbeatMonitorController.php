<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreHeartbeatMonitorRequest;
use App\Http\Requests\Api\V1\UpdateHeartbeatMonitorRequest;
use App\Http\Resources\HeartbeatEventResource;
use App\Http\Resources\HeartbeatMonitorResource;
use App\Http\Resources\IncidentResource;
use App\Models\HeartbeatMonitor;
use App\Services\Heartbeats\HeartbeatTokenService;
use App\Services\Reports\ReportCacheVersion;
use App\Services\StatusPages\StatusPageCacheVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HeartbeatMonitorController extends Controller
{
    public function __construct(
        private readonly HeartbeatTokenService $tokens,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');

        $query = HeartbeatMonitor::query()
            ->with('openIncident')
            ->withCount(['events', 'incidents'])
            ->latest('id');

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $query->where(function ($sub) use ($escaped): void {
                $sub->where('name', 'like', "%{$escaped}%")
                    ->orWhere('description', 'like', "%{$escaped}%")
                    ->orWhere('public_id', 'like', "%{$escaped}%");
            });
        }

        if ($status === 'healthy' || $status === 'up') {
            $query->where('is_active', true)->where('current_status', HeartbeatMonitor::STATUS_UP);
        } elseif ($status === 'down') {
            $query->where('is_active', true)->where('current_status', HeartbeatMonitor::STATUS_DOWN);
        } elseif ($status === 'pending') {
            $query->where('is_active', true)->where('current_status', HeartbeatMonitor::STATUS_PENDING);
        } elseif ($status === 'paused') {
            $query->where('is_active', false);
        }

        $paginator = $query->paginate($perPage);

        $summaryRow = HeartbeatMonitor::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN is_active = true AND current_status = 'up' THEN 1 ELSE 0 END) as healthy")
            ->selectRaw("SUM(CASE WHEN is_active = true AND current_status = 'down' THEN 1 ELSE 0 END) as down_count")
            ->selectRaw("SUM(CASE WHEN is_active = true AND current_status = 'pending' THEN 1 ELSE 0 END) as pending_count")
            ->selectRaw('SUM(CASE WHEN is_active = false THEN 1 ELSE 0 END) as paused')
            ->first();

        return response()->json([
            'data' => HeartbeatMonitorResource::collection($paginator->items())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'summary' => [
                'total' => (int) ($summaryRow->total ?? 0),
                'healthy' => (int) ($summaryRow->healthy ?? 0),
                'down' => (int) ($summaryRow->down_count ?? 0),
                'pending' => (int) ($summaryRow->pending_count ?? 0),
                'paused' => (int) ($summaryRow->paused ?? 0),
            ],
        ]);
    }

    public function store(StoreHeartbeatMonitorRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $generated = $this->tokens->generateToken();

        $monitor = HeartbeatMonitor::query()->create([
            'public_id' => $this->tokens->generatePublicId(),
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) && trim((string) $validated['description']) !== ''
                ? trim((string) $validated['description'])
                : null,
            'token_hash' => $generated['hash'],
            'token_prefix' => $generated['prefix'],
            'expected_interval_minutes' => (int) $validated['expected_interval_minutes'],
            'grace_period_minutes' => (int) $validated['grace_period_minutes'],
            'is_active' => true,
            'current_status' => HeartbeatMonitor::STATUS_PENDING,
            'last_heartbeat_at' => null,
            'next_expected_at' => null,
            'last_incident_at' => null,
        ]);

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Heartbeat monitor created successfully.',
            'data' => HeartbeatMonitorResource::make($monitor->loadCount(['events', 'incidents']))->resolve(),
            'setup' => [
                'token' => $generated['plain'],
                'endpoint_path' => $this->tokens->buildEndpointPath($generated['plain']),
                'endpoint_url' => $this->tokens->buildPublicEndpointUrl($generated['plain']),
            ],
        ], Response::HTTP_CREATED);
    }

    public function show(HeartbeatMonitor $heartbeatMonitor): JsonResponse
    {
        $heartbeatMonitor->load('openIncident')->loadCount(['events', 'incidents']);

        return response()->json([
            'data' => HeartbeatMonitorResource::make($heartbeatMonitor)->resolve(),
        ]);
    }

    public function update(UpdateHeartbeatMonitorRequest $request, HeartbeatMonitor $heartbeatMonitor): JsonResponse
    {
        $validated = $request->validated();

        $updateData = [];
        if (array_key_exists('name', $validated)) {
            $updateData['name'] = trim((string) $validated['name']);
        }
        if (array_key_exists('description', $validated)) {
            $desc = $validated['description'] !== null ? trim((string) $validated['description']) : null;
            $updateData['description'] = $desc !== '' ? $desc : null;
        }
        if (array_key_exists('expected_interval_minutes', $validated)) {
            $newInterval = (int) $validated['expected_interval_minutes'];
            $updateData['expected_interval_minutes'] = $newInterval;
            if ($heartbeatMonitor->is_active && $heartbeatMonitor->last_heartbeat_at !== null) {
                $updateData['next_expected_at'] = $heartbeatMonitor->last_heartbeat_at
                    ->copy()
                    ->addMinutes($newInterval);
            }
        }
        if (array_key_exists('grace_period_minutes', $validated)) {
            $updateData['grace_period_minutes'] = (int) $validated['grace_period_minutes'];
        }

        $heartbeatMonitor->update($updateData);

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Heartbeat monitor updated successfully.',
            'data' => HeartbeatMonitorResource::make(
                $heartbeatMonitor->fresh(['openIncident'])->loadCount(['events', 'incidents']),
            )->resolve(),
        ]);
    }

    public function pause(HeartbeatMonitor $heartbeatMonitor): JsonResponse
    {
        $heartbeatMonitor->update([
            'is_active' => false,
            'next_expected_at' => null,
        ]);

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Heartbeat monitor paused successfully.',
            'data' => HeartbeatMonitorResource::make(
                $heartbeatMonitor->fresh(['openIncident'])->loadCount(['events', 'incidents']),
            )->resolve(),
        ]);
    }

    public function resume(HeartbeatMonitor $heartbeatMonitor): JsonResponse
    {
        $nextExpectedAt = $heartbeatMonitor->last_heartbeat_at !== null
            ? now()->utc()->addMinutes($heartbeatMonitor->expected_interval_minutes)
            : null;

        $heartbeatMonitor->update([
            'is_active' => true,
            'next_expected_at' => $nextExpectedAt,
        ]);

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Heartbeat monitor resumed successfully.',
            'data' => HeartbeatMonitorResource::make(
                $heartbeatMonitor->fresh(['openIncident'])->loadCount(['events', 'incidents']),
            )->resolve(),
        ]);
    }

    public function regenerateToken(HeartbeatMonitor $heartbeatMonitor): JsonResponse
    {
        $generated = $this->tokens->generateToken();

        $heartbeatMonitor->update([
            'token_hash' => $generated['hash'],
            'token_prefix' => $generated['prefix'],
        ]);

        return response()->json([
            'message' => 'Heartbeat token regenerated. The previous token has been immediately revoked.',
            'data' => HeartbeatMonitorResource::make(
                $heartbeatMonitor->fresh(['openIncident'])->loadCount(['events', 'incidents']),
            )->resolve(),
            'setup' => [
                'token' => $generated['plain'],
                'endpoint_path' => $this->tokens->buildEndpointPath($generated['plain']),
                'endpoint_url' => $this->tokens->buildPublicEndpointUrl($generated['plain']),
            ],
        ]);
    }

    public function destroy(HeartbeatMonitor $heartbeatMonitor): JsonResponse
    {
        $heartbeatMonitor->delete();

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Heartbeat monitor deleted successfully.',
        ]);
    }

    public function events(Request $request, HeartbeatMonitor $heartbeatMonitor): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 20)));

        $paginator = $heartbeatMonitor->events()->paginate($perPage);

        return response()->json([
            'data' => HeartbeatEventResource::collection($paginator->items())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    public function incidents(Request $request, HeartbeatMonitor $heartbeatMonitor): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));

        $paginator = $heartbeatMonitor->incidents()
            ->with(['heartbeatMonitor', 'updates'])
            ->paginate($perPage);

        return response()->json([
            'data' => IncidentResource::collection($paginator->items())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }
}
