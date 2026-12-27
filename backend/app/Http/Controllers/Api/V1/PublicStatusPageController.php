<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StatusPage;
use App\Services\StatusPages\PublicStatusPageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PublicStatusPageController extends Controller
{
    public function __construct(
        private readonly PublicStatusPageService $publicService,
    ) {}

    public function show(string $slug): JsonResponse
    {
        $page = $this->findPublishedPage($slug);
        if ($page === null) {
            return $this->notFound();
        }

        return response()->json([
            'data' => $this->publicService->buildStatusPayload($page, false),
        ]);
    }

    public function history(Request $request, string $slug): JsonResponse
    {
        $page = $this->findPublishedPage($slug);
        if ($page === null) {
            return $this->notFound();
        }

        $days = (int) $request->query('days', 30);
        if (! in_array($days, [7, 30], true)) {
            $days = 30;
        }

        return response()->json([
            'data' => $this->publicService->buildHistoryPayload($page, $days, false),
        ]);
    }

    public function incidents(Request $request, string $slug): JsonResponse
    {
        $page = $this->findPublishedPage($slug);
        if ($page === null) {
            return $this->notFound();
        }

        $pageNumber = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(50, (int) $request->query('per_page', 10)));

        return response()->json(
            $this->publicService->buildIncidentsPayload($page, $pageNumber, $perPage, false),
        );
    }

    public function maintenance(string $slug): JsonResponse
    {
        $page = $this->findPublishedPage($slug);
        if ($page === null) {
            return $this->notFound();
        }

        return response()->json([
            'data' => $this->publicService->buildMaintenancePayload($page, false),
        ]);
    }

    public function logo(string $slug): Response
    {
        $page = $this->findPublishedPage($slug);
        if ($page === null || ! $page->logo_path || ! Storage::disk('public')->exists($page->logo_path)) {
            return $this->notFound();
        }

        $mime = Storage::disk('public')->mimeType($page->logo_path) ?: 'image/png';
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return $this->notFound();
        }

        $contents = Storage::disk('public')->get($page->logo_path);

        return response($contents, Response::HTTP_OK, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function findPublishedPage(string $slug): ?StatusPage
    {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
            return null;
        }

        return StatusPage::query()
            ->publiclyAccessible()
            ->where('slug', $slug)
            ->first();
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'message' => 'Resource not found.',
        ], Response::HTTP_NOT_FOUND);
    }
}
