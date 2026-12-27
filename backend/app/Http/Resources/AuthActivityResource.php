<?php

namespace App\Http\Resources;

use App\Models\AuthActivity;
use App\Services\Security\UserAgentParser;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AuthActivity
 */
class AuthActivityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $parsed = UserAgentParser::parse($this->user_agent);

        return [
            'id' => $this->id,
            'event_type' => $this->event_type,
            'event_label' => $this->labelFor($this->event_type),
            'ip_address' => $this->ip_address,
            'browser' => $parsed['browser'],
            'platform' => $parsed['platform'],
            'device_label' => $parsed['label'],
            'metadata' => $this->metadata,
            'created_at' => $this->created_at?->utc()->toISOString(),
        ];
    }

    private function labelFor(string $eventType): string
    {
        return match ($eventType) {
            AuthActivity::EVENT_LOGIN_SUCCEEDED => 'Signed in',
            AuthActivity::EVENT_LOGIN_FAILED => 'Failed sign-in attempt',
            AuthActivity::EVENT_MFA_CHALLENGE_ISSUED => 'MFA verification requested',
            AuthActivity::EVENT_MFA_VERIFIED => 'Authenticator code verified',
            AuthActivity::EVENT_MFA_FAILED => 'Invalid MFA verification',
            AuthActivity::EVENT_RECOVERY_CODE_USED => 'Recovery code used',
            AuthActivity::EVENT_RECOVERY_CODES_REGENERATED => 'Recovery codes regenerated',
            AuthActivity::EVENT_LOGOUT => 'Signed out',
            AuthActivity::EVENT_SESSION_REVOKED => 'Session revoked',
            AuthActivity::EVENT_MFA_ENABLED => 'MFA enabled',
            AuthActivity::EVENT_MFA_DISABLED => 'MFA disabled',
            AuthActivity::EVENT_PASSWORD_CHANGED => 'Password changed',
            default => ucfirst(str_replace('_', ' ', $eventType)),
        };
    }
}
