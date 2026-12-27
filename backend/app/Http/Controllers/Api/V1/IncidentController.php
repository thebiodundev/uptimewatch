<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreIncidentUpdateRequest;
use App\Http\Requests\Api\V1\StorePublicIncidentRequest;
use App\Http\Requests\Api\V1\UpdateIncidentPublicRequest;
use App\Http\Resources\IncidentResource;
use App\Http\Resources\MonitorCheckResource;
use App\Models\Incident;
use App\Models\IncidentUpdate;
use App\Models\MonitorCheck;
use App\Services\Reports\ReportCacheVersion;
use App\Services\StatusPages\PublicTextSanitizer;
use App\Services\StatusPages\StatusPageCacheVersion;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IncidentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 20)));
        $status = (string) $request->query('status', 'all');
        $monitorId = $request->query('monitor_id');
        $range = (string) $request->query('range', '');
        $from = $request->query('from');
        $to = $request->query('to');

        $query = Incident::query()
            ->whereHas('monitor')
            ->with(['monitor', 'updates'])
            ->latest('started_at')
            ->latest('id');

        if (in_array($status, [Incident::STATUS_OPEN, Incident::STATUS_RESOLVED], true)) {
            $query->where('status', $status);
        }

        if (is_numeric($monitorId) && (int) $monitorId > 0) {
            $query->where('monitor_id', (int) $monitorId);
        }

        if (is_string($from) && trim($from) !== '') {
            try {
                $query->where('started_at', '>=', Carbon::parse($from));
            } catch (\Throwable) {
                // Ignore malformed date query values
            }
        } elseif ($range !== '') {
            $since = match ($range) {
                '24h' => now()->subHours(24),
                '7d' => now()->subDays(7),
                '30d' => now()->subDays(30),
                '90d' => now()->subDays(90),
                default => null,
            };

            if ($since !== null) {
                $query->where('started_at', '>=', $since);
            }
        }

        if (is_string($to) && trim($to) !== '') {
            try {
                $query->where('started_at', '<=', Carbon::parse($to));
            } catch (\Throwable) {
                // Ignore malformed date query values
            }
        }

        $paginator = $query->paginate($perPage);

        $openCount = Incident::query()->whereHas('monitor')->open()->count();
        $resolvedCount = Incident::query()->whereHas('monitor')->resolved()->count();

        return response()->json([
            'data' => IncidentResource::collection($paginator->items())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'open_incidents' => $openCount,
                'resolved_incidents' => $resolvedCount,
            ],
        ]);
    }

    public function show(Incident $incident): JsonResponse
    {
        $incident->load(['monitor', 'updates']);

        if ($incident->monitor === null) {
            return response()->json([
                'message' => 'Resource not found.',
            ], Response::HTTP_NOT_FOUND);
        }

        $relatedChecks = MonitorCheck::query()
            ->where('monitor_id', $incident->monitor_id)
            ->where('checked_at', '>=', $incident->started_at->copy()->subMinutes(15))
            ->when(
                $incident->resolved_at !== null,
                fn ($query) => $query->where('checked_at', '<=', $incident->resolved_at->copy()->addMinutes(15)),
            )
            ->latest('checked_at')
            ->limit(25)
            ->get();

        return response()->json([
            'data' => IncidentResource::make($incident)->resolve(),
            'checks' => MonitorCheckResource::collection($relatedChecks)->resolve(),
        ]);
    }

    public function store(StorePublicIncidentRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $publicTitle = PublicTextSanitizer::cleanRequired($validated['public_title']);
        $publicDescription = PublicTextSanitizer::clean($validated['public_description'] ?? null);
        $isPublic = (bool) ($validated['is_public'] ?? true);

        $incident = Incident::query()->create([
            'monitor_id' => (int) $validated['monitor_id'],
            'title' => $publicTitle,
            'description' => $publicDescription,
            'status' => Incident::STATUS_OPEN,
            'is_public' => $isPublic,
            'public_title' => $publicTitle,
            'public_description' => $publicDescription,
            'started_at' => now(),
            'resolved_at' => null,
        ]);

        if ($publicDescription !== null) {
            $incident->updates()->create([
                'status' => $validated['initial_update_status'] ?? IncidentUpdate::STATUS_INVESTIGATING,
                'message' => $publicDescription,
                'is_public' => $isPublic,
            ]);
        }

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();
        $incident->load(['monitor', 'updates']);

        return response()->json([
            'message' => 'Incident created successfully.',
            'data' => IncidentResource::make($incident)->resolve(),
        ], Response::HTTP_CREATED);
    }

    public function updatePublic(UpdateIncidentPublicRequest $request, Incident $incident): JsonResponse
    {
        $validated = $request->validated();

        $incident->update([
            'is_public' => (bool) $validated['is_public'],
            'public_title' => PublicTextSanitizer::clean($validated['public_title'] ?? null),
            'public_description' => PublicTextSanitizer::clean($validated['public_description'] ?? null),
            'public_resolution_message' => PublicTextSanitizer::clean($validated['public_resolution_message'] ?? null),
        ]);

        StatusPageCacheVersion::bump();
        $incident->refresh()->load(['monitor', 'updates']);

        return response()->json([
            'message' => 'Public incident visibility updated successfully.',
            'data' => IncidentResource::make($incident)->resolve(),
        ]);
    }

    public function storeUpdate(StoreIncidentUpdateRequest $request, Incident $incident): JsonResponse
    {
        $validated = $request->validated();
        $cleanMessage = PublicTextSanitizer::cleanRequired($validated['message']);
        $isPublic = (bool) ($validated['is_public'] ?? true);

        $incident->updates()->create([
            'status' => $validated['status'],
            'message' => $cleanMessage,
            'is_public' => $isPublic,
        ]);

        $shouldResolve = (bool) ($validated['resolve_incident'] ?? false)
            || $validated['status'] === IncidentUpdate::STATUS_RESOLVED;

        if ($shouldResolve && $incident->status !== Incident::STATUS_RESOLVED) {
            $incident->update([
                'status' => Incident::STATUS_RESOLVED,
                'resolved_at' => now(),
                'public_resolution_message' => $incident->public_resolution_message ?: $cleanMessage,
            ]);
            ReportCacheVersion::bump();
        }

        StatusPageCacheVersion::bump();
        $incident->refresh()->load(['monitor', 'updates']);

        return response()->json([
            'message' => 'Incident update posted successfully.',
            'data' => IncidentResource::make($incident)->resolve(),
        ], Response::HTTP_CREATED);
    }

    public function resolve(Request $request, Incident $incident): JsonResponse
    {
        $validated = $request->validate([
            'public_resolution_message' => ['nullable', 'string', 'max:2000'],
        ]);

        $resolutionMsg = PublicTextSanitizer::clean($validated['public_resolution_message'] ?? null);

        $incident->update([
            'status' => Incident::STATUS_RESOLVED,
            'resolved_at' => $incident->resolved_at ?? now(),
            'public_resolution_message' => $resolutionMsg ?? $incident->public_resolution_message,
        ]);

        if ($resolutionMsg !== null) {
            $incident->updates()->create([
                'status' => IncidentUpdate::STATUS_RESOLVED,
                'message' => $resolutionMsg,
                'is_public' => (bool) $incident->is_public,
            ]);
        }

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();
        $incident->refresh()->load(['monitor', 'updates']);

        return response()->json([
            'message' => 'Incident resolved successfully.',
            'data' => IncidentResource::make($incident)->resolve(),
        ]);
    }
}
