<?php

namespace App\Http\Resources;

use App\Models\HeartbeatEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HeartbeatEvent
 */
class HeartbeatEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $rawMetadata = is_array($this->metadata) ? $this->metadata : [];
        $userAgent = isset($rawMetadata['user_agent']) && is_string($rawMetadata['user_agent'])
            ? $rawMetadata['user_agent']
            : null;
        $extraMetadata = array_diff_key($rawMetadata, ['user_agent' => true]);

        return [
            'id' => $this->id,
            'heartbeat_monitor_id' => $this->heartbeat_monitor_id,
            'received_at' => $this->received_at->utc()->toISOString(),
            'user_agent' => $userAgent,
            'metadata' => $extraMetadata !== [] ? $extraMetadata : null,
            'created_at' => $this->created_at?->utc()->toISOString(),
        ];
    }
}
