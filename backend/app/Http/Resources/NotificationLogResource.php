<?php

namespace App\Http\Resources;

use App\Models\NotificationLog;
use App\Services\Notifications\SecretRedactor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin NotificationLog
 */
class NotificationLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'monitor_id' => $this->monitor_id,
            'heartbeat_monitor_id' => $this->heartbeat_monitor_id,
            'incident_id' => $this->incident_id,
            'monitor' => $this->whenLoaded('monitor', fn (): ?array => $this->monitor ? [
                'id' => $this->monitor->id,
                'name' => $this->monitor->name,
                'url' => $this->monitor->url,
            ] : null),
            'heartbeat_monitor' => $this->whenLoaded('heartbeatMonitor', fn (): ?array => $this->heartbeatMonitor ? [
                'id' => $this->heartbeatMonitor->id,
                'name' => $this->heartbeatMonitor->name,
                'public_id' => $this->heartbeatMonitor->public_id,
            ] : null),
            'channel' => $this->channel,
            'event_type' => $this->event_type,
            'recipient' => $this->recipient,
            'subject' => $this->subject,
            'message' => SecretRedactor::sanitize($this->message, 1000) ?? '',
            'status' => $this->status,
            'provider_response' => SecretRedactor::sanitize($this->provider_response),
            'error_message' => SecretRedactor::sanitize($this->error_message),
            'attempts' => $this->attempts,
            'sent_at' => $this->sent_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
