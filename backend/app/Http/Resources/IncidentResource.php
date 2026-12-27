<?php

namespace App\Http\Resources;

use App\Models\Incident;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Incident
 */
class IncidentResource extends JsonResource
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
                'current_status' => $this->monitor->current_status,
                'is_active' => $this->monitor->is_active,
            ] : null),
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status,
            'is_public' => (bool) ($this->is_public ?? false),
            'public_title' => $this->public_title,
            'public_description' => $this->public_description,
            'public_resolution_message' => $this->public_resolution_message,
            'updates' => $this->whenLoaded('updates', fn () => $this->updates->map(
                static fn ($update): array => [
                    'id' => $update->id,
                    'status' => $update->status,
                    'message' => $update->message,
                    'is_public' => (bool) $update->is_public,
                    'created_at' => $update->created_at?->toISOString(),
                ],
            )->values()->all()),
            'started_at' => $this->started_at?->toISOString(),
            'resolved_at' => $this->resolved_at?->toISOString(),
            'duration_seconds' => $this->durationSeconds(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
