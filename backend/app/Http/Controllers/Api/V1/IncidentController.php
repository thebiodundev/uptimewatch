<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\IncidentResource;
use App\Http\Resources\MonitorCheckResource;
use App\Models\Incident;
use App\Models\MonitorCheck;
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
            ->with('monitor')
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
        $incident->load('monitor');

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
}
