<?php

namespace App\Http\Resources;

use App\Models\Monitor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Monitor
 */
class MonitorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url,
            'description' => $this->description,
            'check_interval' => $this->check_interval,
            'timeout' => $this->timeout,
            'expected_status_codes' => $this->expected_status_codes,
            'is_active' => $this->is_active,
            'sla_target_percent' => $this->sla_target_percent !== null ? round((float) $this->sla_target_percent, 3) : null,
            'current_status' => $this->current_status ?? Monitor::STATUS_UNKNOWN,
            'last_checked_at' => $this->last_checked_at?->toISOString(),
            'next_check_at' => $this->next_check_at?->toISOString(),
            'consecutive_failures' => (int) ($this->consecutive_failures ?? 0),
            'last_response_time_ms' => $this->last_response_time_ms,
            'last_http_status' => $this->last_http_status,
            'last_error' => $this->last_error,
            'check_in_progress' => $this->isCheckInProgress(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
