<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreStatusPageRequest;
use App\Http\Requests\Api\V1\UpdateStatusPageRequest;
use App\Http\Requests\Api\V1\UploadStatusPageLogoRequest;
use App\Http\Resources\StatusPageResource;
use App\Models\StatusPage;
use App\Services\StatusPages\PublicStatusPageService;
use App\Services\StatusPages\StatusPageCacheVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class StatusPageController extends Controller
{
    public function __construct(
        private readonly PublicStatusPageService $publicService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(50, (int) $request->query('per_page', 15)));
        $search = trim((string) $request->query('search', ''));

        $query = StatusPage::query()
            ->withCount('services')
            ->with([
                'groups' => static fn ($q) => $q->where('is_visible', true)->with([
                    'services' => static fn ($sq) => $sq->where('is_visible', true)->with(['monitor', 'heartbeatMonitor']),
                ]),
                'maintenanceWindows' => static fn ($q) => $q
                    ->where('is_public', true)
                    ->where('status', '!=', \App\Models\MaintenanceWindow::STATUS_CANCELLED)
                    ->with('services'),
            ])
            ->latest('id');

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $query->where(function ($subQuery) use ($escaped): void {
                $subQuery
                    ->where('name', 'like', "%{$escaped}%")
                    ->orWhere('slug', 'like', "%{$escaped}%")
                    ->orWhere('organization_name', 'like', "%{$escaped}%");
            });
        }

        $paginator = $query->paginate($perPage);

        $items = collect($paginator->items())->map(function (StatusPage $page): array {
            $base = StatusPageResource::make($page)->resolve();
            $base['overall'] = $this->publicService->computeOverallForAdmin($page);

            return $base;
        })->values()->all();

        return response()->json([
            'data' => $items,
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

    public function store(StoreStatusPageRequest $request): JsonResponse
    {
        $page = StatusPage::query()->create($request->statusPageAttributes());
        StatusPageCacheVersion::bump();

        $page->load(['groups.services.monitor', 'groups.services.heartbeatMonitor']);
        $data = StatusPageResource::make($page)->resolve();
        $data['overall'] = $this->publicService->computeOverallForAdmin($page);

        return response()->json([
            'message' => 'Status page created successfully.',
            'data' => $data,
        ], Response::HTTP_CREATED);
    }

    public function show(StatusPage $statusPage): JsonResponse
    {
        $statusPage->load(['groups.services.monitor', 'groups.services.heartbeatMonitor']);
        $statusPage->loadCount('services');

        $data = StatusPageResource::make($statusPage)->resolve();
        $data['overall'] = $this->publicService->computeOverallForAdmin($statusPage);

        return response()->json([
            'data' => $data,
        ]);
    }

    public function update(UpdateStatusPageRequest $request, StatusPage $statusPage): JsonResponse
    {
        $statusPage->update($request->statusPageAttributes());
        StatusPageCacheVersion::bump();

        $statusPage->refresh()->load(['groups.services.monitor', 'groups.services.heartbeatMonitor']);
        $statusPage->loadCount('services');

        $data = StatusPageResource::make($statusPage)->resolve();
        $data['overall'] = $this->publicService->computeOverallForAdmin($statusPage);

        return response()->json([
            'message' => 'Status page updated successfully.',
            'data' => $data,
        ]);
    }

    public function destroy(StatusPage $statusPage): JsonResponse
    {
        if ($statusPage->logo_path && Storage::disk('public')->exists($statusPage->logo_path)) {
            Storage::disk('public')->delete($statusPage->logo_path);
        }

        $statusPage->delete();
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Status page deleted successfully.',
        ]);
    }

    public function publish(StatusPage $statusPage): JsonResponse
    {
        $statusPage->update(['is_published' => true]);
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Status page published successfully.',
            'data' => StatusPageResource::make($statusPage->fresh())->resolve(),
        ]);
    }

    public function unpublish(StatusPage $statusPage): JsonResponse
    {
        $statusPage->update(['is_published' => false]);
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Status page unpublished successfully.',
            'data' => StatusPageResource::make($statusPage->fresh())->resolve(),
        ]);
    }

    public function uploadLogo(UploadStatusPageLogoRequest $request, StatusPage $statusPage): JsonResponse
    {
        $file = $request->file('logo');
        if ($file === null) {
            return response()->json([
                'message' => 'No logo image uploaded.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $extension = match ($file->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };

        $filename = 'status-page-'.$statusPage->id.'-'.Str::random(16).'.'.$extension;
        $storedPath = $file->storeAs('status-page-logos', $filename, 'public');

        if ($statusPage->logo_path && $statusPage->logo_path !== $storedPath && Storage::disk('public')->exists($statusPage->logo_path)) {
            Storage::disk('public')->delete($statusPage->logo_path);
        }

        $statusPage->update(['logo_path' => $storedPath]);
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Logo uploaded successfully.',
            'data' => StatusPageResource::make($statusPage->fresh())->resolve(),
        ]);
    }

    public function deleteLogo(StatusPage $statusPage): JsonResponse
    {
        if ($statusPage->logo_path && Storage::disk('public')->exists($statusPage->logo_path)) {
            Storage::disk('public')->delete($statusPage->logo_path);
        }

        $statusPage->update(['logo_path' => null]);
        StatusPageCacheVersion::bump();

        return response()->json([
            'message' => 'Logo removed successfully.',
            'data' => StatusPageResource::make($statusPage->fresh())->resolve(),
        ]);
    }

    public function logo(StatusPage $statusPage): Response
    {
        if (! $statusPage->logo_path || ! Storage::disk('public')->exists($statusPage->logo_path)) {
            return response()->json(['message' => 'Resource not found.'], Response::HTTP_NOT_FOUND);
        }

        $mime = Storage::disk('public')->mimeType($statusPage->logo_path) ?: 'image/png';
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return response()->json(['message' => 'Resource not found.'], Response::HTTP_NOT_FOUND);
        }

        return response(Storage::disk('public')->get($statusPage->logo_path), Response::HTTP_OK, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Preview an unpublished or private status page safely without making it public.
     */
    public function preview(Request $request, StatusPage $statusPage): JsonResponse
    {
        $days = (int) $request->query('days', 30);
        if (! in_array($days, [7, 30], true)) {
            $days = 30;
        }

        return response()->json([
            'data' => [
                'status' => $this->publicService->buildStatusPayload($statusPage, true),
                'history' => $this->publicService->buildHistoryPayload($statusPage, $days, true),
                'incidents' => $this->publicService->buildIncidentsPayload($statusPage, 1, 10, true),
                'maintenance' => $this->publicService->buildMaintenancePayload($statusPage, true),
            ],
        ]);
    }
}
