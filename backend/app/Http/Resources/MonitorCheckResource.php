<?php

namespace App\Http\Resources;

use App\Models\MonitorCheck;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MonitorCheck
 */
class MonitorCheckResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'monitor_id' => $this->monitor_id,
            'monitor' => $this->whenLoaded('monitor', fn (): ?array => $this->monitor ? [
                'id' => $this->monitor->id,
                'name' => $this->monitor->name,
                'url' => $this->monitor->url,
            ] : null),
            'status' => $this->status,
            'http_status_code' => $this->http_status_code,
            'response_time_ms' => $this->response_time_ms,
            'error_message' => $this->error_message,
            'checked_at' => $this->checked_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
