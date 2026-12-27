<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\IncidentResource;
use App\Http\Resources\MonitorCheckResource;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonitorHistoryController extends Controller
{
    public function checks(Request $request, Monitor $monitor): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 20)));
        $status = (string) $request->query('status', 'all');

        $query = $monitor->checks()
            ->with('monitor')
            ->latest('checked_at')
            ->latest('id');

        if (in_array($status, [MonitorCheck::STATUS_UP, MonitorCheck::STATUS_DOWN], true)) {
            $query->where('status', $status);
        }

        $this->applyDateRangeFilter($query, $request, 'checked_at');

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => MonitorCheckResource::collection($paginator->items())->resolve(),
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

    public function allChecks(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 20)));
        $status = (string) $request->query('status', 'all');
        $monitorId = $request->query('monitor_id');

        $query = MonitorCheck::query()
            ->whereHas('monitor')
            ->with('monitor')
            ->latest('checked_at')
            ->latest('id');

        if (is_numeric($monitorId) && (int) $monitorId > 0) {
            $query->where('monitor_id', (int) $monitorId);
        }

        if (in_array($status, [MonitorCheck::STATUS_UP, MonitorCheck::STATUS_DOWN], true)) {
            $query->where('status', $status);
        }

        $this->applyDateRangeFilter($query, $request, 'checked_at');

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => MonitorCheckResource::collection($paginator->items())->resolve(),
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

    public function incidents(Request $request, Monitor $monitor): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 20)));
        $status = (string) $request->query('status', 'all');

        $query = $monitor->incidents()
            ->with('monitor')
            ->latest('started_at')
            ->latest('id');

        if (in_array($status, [Incident::STATUS_OPEN, Incident::STATUS_RESOLVED], true)) {
            $query->where('status', $status);
        }

        $this->applyDateRangeFilter($query, $request, 'started_at');

        $paginator = $query->paginate($perPage);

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

    /**
     * @param  Builder<\Illuminate\Database\Eloquent\Model>|Relation<\Illuminate\Database\Eloquent\Model, \Illuminate\Database\Eloquent\Model, mixed>  $query
     */
    private function applyDateRangeFilter(Builder|Relation $query, Request $request, string $column): void
    {
        $range = (string) $request->query('range', '');
        $from = $request->query('from');
        $to = $request->query('to');

        if (is_string($from) && trim($from) !== '') {
            try {
                $query->where($column, '>=', Carbon::parse($from));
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
                $query->where($column, '>=', $since);
            }
        }

        if (is_string($to) && trim($to) !== '') {
            try {
                $query->where($column, '<=', Carbon::parse($to));
            } catch (\Throwable) {
                // Ignore malformed date query values
            }
        }
    }
}
