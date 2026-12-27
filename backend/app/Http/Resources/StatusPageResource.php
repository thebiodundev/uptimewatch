<?php

namespace App\Http\Resources;

use App\Models\StatusPage;
use App\Models\StatusPageGroup;
use App\Models\StatusPageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StatusPage
 */
class StatusPageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'public_path' => '/status/'.$this->slug,
            'description' => $this->description,
            'organization_name' => $this->organization_name,
            'logo_url' => $this->adminLogoUrl(),
            'has_logo' => $this->logo_path !== null,
            'brand_primary_color' => $this->brand_primary_color,
            'brand_accent_color' => $this->brand_accent_color,
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
            'is_published' => $this->is_published,
            'is_public' => $this->is_public,
            'services_count' => $this->whenCounted('services', fn () => $this->services_count),
            'groups' => $this->whenLoaded('groups', fn () => $this->groups->map(
                static fn (StatusPageGroup $group): array => [
                    'id' => $group->id,
                    'status_page_id' => $group->status_page_id,
                    'name' => $group->name,
                    'description' => $group->description,
                    'display_order' => $group->display_order,
                    'is_visible' => $group->is_visible,
                    'services' => $group->relationLoaded('services')
                        ? $group->services->map(static fn (StatusPageService $service): array => [
                            'id' => $service->id,
                            'status_page_id' => $service->status_page_id,
                            'status_page_group_id' => $service->status_page_group_id,
                            'monitor_id' => $service->monitor_id,
                            'heartbeat_monitor_id' => $service->heartbeat_monitor_id,
                            'service_type' => $service->heartbeat_monitor_id !== null ? 'heartbeat' : 'website',
                            'display_name' => $service->display_name,
                            'public_name' => $service->publicName(),
                            'description' => $service->description,
                            'display_order' => $service->display_order,
                            'is_visible' => $service->is_visible,
                            'monitor' => $service->relationLoaded('monitor') && $service->monitor ? [
                                'id' => $service->monitor->id,
                                'name' => $service->monitor->name,
                                'url' => $service->monitor->url,
                                'is_active' => $service->monitor->is_active,
                                'current_status' => $service->monitor->current_status,
                                'last_response_time_ms' => $service->monitor->last_response_time_ms,
                                'last_checked_at' => $service->monitor->last_checked_at?->toISOString(),
                            ] : null,
                            'heartbeat_monitor' => $service->relationLoaded('heartbeatMonitor') && $service->heartbeatMonitor ? [
                                'id' => $service->heartbeatMonitor->id,
                                'public_id' => $service->heartbeatMonitor->public_id,
                                'name' => $service->heartbeatMonitor->name,
                                'is_active' => $service->heartbeatMonitor->is_active,
                                'current_status' => $service->heartbeatMonitor->current_status,
                                'expected_interval_minutes' => $service->heartbeatMonitor->expected_interval_minutes,
                                'last_heartbeat_at' => $service->heartbeatMonitor->last_heartbeat_at?->toISOString(),
                            ] : null,
                        ])->values()->all()
                        : [],
                ],
            )->values()->all()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
