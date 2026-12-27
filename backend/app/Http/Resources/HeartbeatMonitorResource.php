<?php

namespace App\Http\Resources;

use App\Models\HeartbeatMonitor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HeartbeatMonitor
 */
class HeartbeatMonitorResource extends JsonResource
{
    /**
     * Never exposes token_hash or full plaintext token.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $displayStatus = ! $this->is_active
            ? 'paused'
            : match ($this->current_status) {
                HeartbeatMonitor::STATUS_UP => 'healthy',
                HeartbeatMonitor::STATUS_DOWN => 'down',
                default => 'pending',
            };

        return [
            'id' => $this->id,
            'public_id' => $this->public_id,
            'name' => $this->name,
            'description' => $this->description,
            'token_prefix' => $this->token_prefix,
            'expected_interval_minutes' => $this->expected_interval_minutes,
            'grace_period_minutes' => $this->grace_period_minutes,
            'is_active' => $this->is_active,
            'current_status' => $this->current_status,
            'display_status' => $displayStatus,
            'last_heartbeat_at' => $this->last_heartbeat_at?->utc()->toISOString(),
            'next_expected_at' => $this->next_expected_at?->utc()->toISOString(),
            'deadline_at' => $this->deadlineAt()?->utc()->toISOString(),
            'last_incident_at' => $this->last_incident_at?->utc()->toISOString(),
            'events_count' => $this->whenCounted('events', fn (): int => (int) $this->events_count),
            'incidents_count' => $this->whenCounted('incidents', fn (): int => (int) $this->incidents_count),
            'open_incident' => $this->whenLoaded('openIncident', fn (): ?array => $this->openIncident ? [
                'id' => $this->openIncident->id,
                'title' => $this->openIncident->title,
                'started_at' => $this->openIncident->started_at->utc()->toISOString(),
                'duration_seconds' => $this->openIncident->durationSeconds(),
            ] : null),
            'created_at' => $this->created_at?->utc()->toISOString(),
            'updated_at' => $this->updated_at?->utc()->toISOString(),
        ];
    }
}
