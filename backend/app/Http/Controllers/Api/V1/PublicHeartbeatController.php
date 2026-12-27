<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Heartbeats\HeartbeatIngestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicHeartbeatController extends Controller
{
    public function __construct(
        private readonly HeartbeatIngestionService $ingestion,
    ) {}

    public function ping(Request $request, string $token): JsonResponse
    {
        $metadata = [];
        $allowedFields = ['note', 'status', 'job', 'environment', 'host'];
        foreach ($allowedFields as $field) {
            $val = $request->input($field);
            if (is_scalar($val)) {
                $metadata[$field] = (string) $val;
            }
        }

        $result = $this->ingestion->ingest(
            plainToken: $token,
            userAgent: $request->userAgent(),
            metadata: $metadata,
        );

        if ($result['outcome'] === 'not_found') {
            return response()->json([
                'message' => 'Invalid heartbeat endpoint.',
            ], Response::HTTP_NOT_FOUND);
        }

        if ($result['outcome'] === 'paused') {
            return response()->json([
                'message' => 'Heartbeat monitor is paused.',
            ], Response::HTTP_CONFLICT);
        }

        return response()->json([
            'status' => 'ok',
            'received_at' => $result['received_at'] ?? now()->utc()->toISOString(),
        ], Response::HTTP_OK);
    }
}
