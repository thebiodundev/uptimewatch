<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreStatusPageGroupRequest;
use App\Http\Requests\Api\V1\StoreStatusPageServiceRequest;
use App\Http\Requests\Api\V1\UpdateStatusPageServiceRequest;
use App\Models\StatusPage;
use App\Models\StatusPageGroup;
use App\Models\StatusPageService;
use App\Services\StatusPages\PublicTextSanitizer;
use App\Services\StatusPages\StatusPageCacheVersion;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class StatusPageStructureController extends Controller
{
    public function storeGroup(StoreStatusPageGroupRequest $request, StatusPage $statusPage): JsonResponse
    {
        $validated = $request->validated();
        $nextOrder = (int) $statusPage->groups()->max('display_order') + 1;

        $group = $statusPage->groups()->create([
            'name' => PublicTextSanitizer::cleanRequired($validated['name']),
            'description' => PublicTextSanitizer::clean($validated['description'] ?? null),
            'display_order' => $validated['display_order'] ?? $nextOrder,
            'is_visible' => (bool) ($validated['is_visible'] ?? true),
        ]);

        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Service group created successfully.',
            'data' => $group,
        ], Response::HTTP_CREATED);
    }

    public function updateGroup(
        StoreStatusPageGroupRequest $request,
        StatusPage $statusPage,
        StatusPageGroup $group,
    ): JsonResponse {
        if ($group->status_page_id !== $statusPage->id) {
            return response()->json(['message' => 'Resource not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validated();
        $group->update([
            'name' => PublicTextSanitizer::cleanRequired($validated['name']),
            'description' => PublicTextSanitizer::clean($validated['description'] ?? null),
            'display_order' => $validated['display_order'] ?? $group->display_order,
            'is_visible' => array_key_exists('is_visible', $validated)
                ? (bool) $validated['is_visible']
                : $group->is_visible,
        ]);

        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Service group updated successfully.',
            'data' => $group->fresh(),
        ]);
    }

    public function destroyGroup(StatusPage $statusPage, StatusPageGroup $group): JsonResponse
    {
        if ($group->status_page_id !== $statusPage->id) {
            return response()->json(['message' => 'Resource not found.'], Response::HTTP_NOT_FOUND);
        }

        $group->delete();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Service group deleted successfully.',
        ]);
    }

    public function storeService(
        StoreStatusPageServiceRequest $request,
        StatusPage $statusPage,
        StatusPageGroup $group,
    ): JsonResponse {
        if ($group->status_page_id !== $statusPage->id) {
            return response()->json(['message' => 'Resource not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validated();
        $nextOrder = (int) $group->services()->max('display_order') + 1;

        $service = StatusPageService::query()->create([
            'status_page_id' => $statusPage->id,
            'status_page_group_id' => $group->id,
            'monitor_id' => isset($validated['monitor_id']) ? (int) $validated['monitor_id'] : null,
            'heartbeat_monitor_id' => isset($validated['heartbeat_monitor_id']) ? (int) $validated['heartbeat_monitor_id'] : null,
            'display_name' => PublicTextSanitizer::clean($validated['display_name'] ?? null),
            'description' => PublicTextSanitizer::clean($validated['description'] ?? null),
            'display_order' => $validated['display_order'] ?? $nextOrder,
            'is_visible' => (bool) ($validated['is_visible'] ?? true),
        ]);

        $service->load(['monitor', 'heartbeatMonitor']);
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Service assigned to status page group successfully.',
            'data' => $service,
        ], Response::HTTP_CREATED);
    }

    public function updateService(
        UpdateStatusPageServiceRequest $request,
        StatusPage $statusPage,
        StatusPageService $service,
    ): JsonResponse {
        if ($service->status_page_id !== $statusPage->id) {
            return response()->json(['message' => 'Resource not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validated();
        $updateData = [];

        if (array_key_exists('status_page_group_id', $validated)) {
            $updateData['status_page_group_id'] = (int) $validated['status_page_group_id'];
        }
        if (array_key_exists('display_name', $validated)) {
            $updateData['display_name'] = PublicTextSanitizer::clean($validated['display_name']);
        }
        if (array_key_exists('description', $validated)) {
            $updateData['description'] = PublicTextSanitizer::clean($validated['description']);
        }
        if (array_key_exists('display_order', $validated)) {
            $updateData['display_order'] = (int) $validated['display_order'];
        }
        if (array_key_exists('is_visible', $validated)) {
            $updateData['is_visible'] = (bool) $validated['is_visible'];
        }

        $service->update($updateData);
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Service updated successfully.',
            'data' => $service->fresh(['monitor', 'heartbeatMonitor']),
        ]);
    }

    public function destroyService(StatusPage $statusPage, StatusPageService $service): JsonResponse
    {
        if ($service->status_page_id !== $statusPage->id) {
            return response()->json(['message' => 'Resource not found.'], Response::HTTP_NOT_FOUND);
        }

        $service->delete();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Monitor removed from status page successfully.',
        ]);
    }
}
