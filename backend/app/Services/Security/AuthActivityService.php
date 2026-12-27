<?php

namespace App\Services\Security;

use App\Models\AuthActivity;
use App\Models\User;
use Illuminate\Http\Request;

class AuthActivityService
{
    public const RETENTION_DAYS = 180;

    /**
     * Record an authentication or account-security event safely (never stores passwords, codes, or secrets).
     *
     * @param  array<string, scalar|null>  $metadata
     */
    public function record(
        string $eventType,
        ?User $user,
        Request $request,
        array $metadata = [],
    ): AuthActivity {
        $ua = substr((string) ($request->userAgent() ?? ''), 0, 512) ?: null;
        $parsed = UserAgentParser::parse($ua);

        $safeMetadata = [];
        foreach ($metadata as $key => $value) {
            if (preg_match('/password|secret|token|code|hash/i', (string) $key) === 1 && $key !== 'remaining_recovery_codes') {
                continue;
            }
            if ($value !== null) {
                $safeMetadata[$key] = is_string($value) ? substr($value, 0, 200) : $value;
            }
        }
        $safeMetadata['device'] = $parsed['label'];

        return AuthActivity::query()->create([
            'user_id' => $user?->id,
            'event_type' => $eventType,
            'ip_address' => $request->ip(),
            'user_agent' => $ua,
            'device_hash' => $parsed['device_hash'],
            'metadata' => $safeMetadata,
            'created_at' => now()->utc(),
        ]);
    }

    /**
     * Determine whether a successful login came from a browser/OS pair not previously seen
     * for this administrator (returns false on the administrator's very first recorded login).
     */
    public function isNewDeviceForUser(User $user, ?string $userAgent): bool
    {
        $hasPriorLogin = AuthActivity::query()
            ->where('user_id', $user->id)
            ->where('event_type', AuthActivity::EVENT_LOGIN_SUCCEEDED)
            ->exists();

        if (! $hasPriorLogin) {
            return false;
        }

        $parsed = UserAgentParser::parse($userAgent);

        $seenDevice = AuthActivity::query()
            ->where('user_id', $user->id)
            ->where('event_type', AuthActivity::EVENT_LOGIN_SUCCEEDED)
            ->where('device_hash', $parsed['device_hash'])
            ->exists();

        return ! $seenDevice;
    }

    public function recentFailedLoginsCount(int $minutes = 15): int
    {
        return AuthActivity::query()
            ->whereIn('event_type', [
                AuthActivity::EVENT_LOGIN_FAILED,
                AuthActivity::EVENT_MFA_FAILED,
            ])
            ->where('created_at', '>=', now()->utc()->subMinutes($minutes))
            ->count();
    }
}
