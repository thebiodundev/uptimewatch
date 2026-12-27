<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMaintenanceWindowRequest;
use App\Models\MaintenanceWindow;
use App\Models\StatusPage;
use App\Models\StatusPageService;
use App\Services\StatusPages\PublicTextSanitizer;
use App\Services\StatusPages\StatusPageCacheVersion;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class MaintenanceWindowController extends Controller
{
    public function index(StatusPage $statusPage): JsonResponse
    {
        $windows = $statusPage->maintenanceWindows()
            ->with('services.monitor')
            ->get()
            ->map(fn (MaintenanceWindow $w): array => $this->formatAdmin($w))
            ->values()
            ->all();

        return response()->json([
            'data' => $windows,
        ]);
    }

    public function store(StoreMaintenanceWindowRequest $request, StatusPage $statusPage): JsonResponse
    {
        $validated = $request->validated();
        $tz = (string) $validated['timezone'];
        $startUtc = $request->parseToUtc((string) $validated['scheduled_start_at'], $tz);
        $endUtc = $request->parseToUtc((string) $validated['scheduled_end_at'], $tz);

        $window = $statusPage->maintenanceWindows()->create([
            'title' => PublicTextSanitizer::cleanRequired($validated['title']),
            'description' => PublicTextSanitizer::clean($validated['description'] ?? null),
            'scheduled_start_at' => $startUtc,
            'scheduled_end_at' => $endUtc,
            'timezone' => $tz,
            'status' => $validated['status'] ?? MaintenanceWindow::STATUS_SCHEDULED,
            'is_public' => (bool) ($validated['is_public'] ?? true),
        ]);

        if (isset($validated['service_ids']) && is_array($validated['service_ids'])) {
            $window->services()->sync($validated['service_ids']);
        }

        StatusPageCacheVersion::bump();
        $window->load('services.monitor');

        return response()->json([
            'message' => 'Maintenance window scheduled successfully.',
            'data' => $this->formatAdmin($window),
        ], Response::HTTP_CREATED);
    }

    public function update(
        StoreMaintenanceWindowRequest $request,
        StatusPage $statusPage,
        MaintenanceWindow $maintenance,
    ): JsonResponse {
        if ($maintenance->status_page_id !== $statusPage->id) {
            return response()->json(['message' => 'Resource not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validated();
        $tz = (string) $validated['timezone'];
        $startUtc = $request->parseToUtc((string) $validated['scheduled_start_at'], $tz);
        $endUtc = $request->parseToUtc((string) $validated['scheduled_end_at'], $tz);

        $maintenance->update([
            'title' => PublicTextSanitizer::cleanRequired($validated['title']),
            'description' => PublicTextSanitizer::clean($validated['description'] ?? null),
            'scheduled_start_at' => $startUtc,
            'scheduled_end_at' => $endUtc,
            'timezone' => $tz,
            'status' => $validated['status'] ?? $maintenance->status,
            'is_public' => array_key_exists('is_public', $validated)
                ? (bool) $validated['is_public']
                : $maintenance->is_public,
        ]);

        if (array_key_exists('service_ids', $validated) && is_array($validated['service_ids'])) {
            $maintenance->services()->sync($validated['service_ids']);
        }

        StatusPageCacheVersion::bump();
        $maintenance->refresh()->load('services.monitor');

        return response()->json([
            'message' => 'Maintenance window updated successfully.',
            'data' => $this->formatAdmin($maintenance),
        ]);
    }

    public function complete(StatusPage $statusPage, MaintenanceWindow $maintenance): JsonResponse
    {
        if ($maintenance->status_page_id !== $statusPage->id) {
            return response()->json(['message' => 'Resource not found.'], Response::HTTP_NOT_FOUND);
        }

        $maintenance->update(['status' => MaintenanceWindow::STATUS_COMPLETED]);
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Maintenance marked as completed.',
            'data' => $this->formatAdmin($maintenance->fresh('services.monitor')),
        ]);
    }

    public function cancel(StatusPage $statusPage, MaintenanceWindow $maintenance): JsonResponse
    {
        if ($maintenance->status_page_id !== $statusPage->id) {
            return response()->json(['message' => 'Resource not found.'], Response::HTTP_NOT_FOUND);
        }

        $maintenance->update(['status' => MaintenanceWindow::STATUS_CANCELLED]);
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Maintenance cancelled.',
            'data' => $this->formatAdmin($maintenance->fresh('services.monitor')),
        ]);
    }

    public function destroy(StatusPage $statusPage, MaintenanceWindow $maintenance): JsonResponse
    {
        if ($maintenance->status_page_id !== $statusPage->id) {
            return response()->json(['message' => 'Resource not found.'], Response::HTTP_NOT_FOUND);
        }

        $maintenance->delete();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Maintenance window deleted.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAdmin(MaintenanceWindow $window): array
    {
        $tz = $window->timezone ?: 'UTC';

        return [
            'id' => $window->id,
            'status_page_id' => $window->status_page_id,
            'title' => $window->title,
            'description' => $window->description,
            'scheduled_start_at' => $window->scheduled_start_at->utc()->toISOString(),
            'scheduled_end_at' => $window->scheduled_end_at->utc()->toISOString(),
            'scheduled_start_local' => $window->scheduled_start_at->copy()->setTimezone($tz)->format('Y-m-d\TH:i'),
            'scheduled_end_local' => $window->scheduled_end_at->copy()->setTimezone($tz)->format('Y-m-d\TH:i'),
            'scheduled_start_display' => $window->scheduled_start_at->copy()->setTimezone($tz)->format('M j, Y H:i T'),
            'scheduled_end_display' => $window->scheduled_end_at->copy()->setTimezone($tz)->format('M j, Y H:i T'),
            'timezone' => $tz,
            'status' => $window->status,
            'effective_status' => $window->effectiveStatus(),
            'is_public' => $window->is_public,
            'service_ids' => $window->services->pluck('id')->values()->all(),
            'services' => $window->services->map(static fn (StatusPageService $svc): array => [
                'id' => $svc->id,
                'name' => $svc->publicName(),
            ])->values()->all(),
            'created_at' => $window->created_at?->toISOString(),
            'updated_at' => $window->updated_at?->toISOString(),
        ];
    }
}
