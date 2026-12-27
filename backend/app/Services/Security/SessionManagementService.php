<?php

namespace App\Services\Security;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SessionManagementService
{
    /**
     * List active, non-expired authenticated sessions for the administrator.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listActiveSessions(User $user, Request $request): array
    {
        $currentSessionId = $request->hasSession() ? $request->session()->getId() : '';
        $lifetimeMinutes = max(1, (int) config('session.lifetime', 120));
        $cutoff = now()->utc()->subMinutes($lifetimeMinutes)->getTimestamp();
        $table = (string) config('session.table', 'sessions');

        $rows = DB::table($table)
            ->where('user_id', $user->id)
            ->where('last_activity', '>=', $cutoff)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);

        $sessions = [];
        $hasCurrentInDb = false;

        foreach ($rows as $row) {
            $isCurrent = $currentSessionId !== '' && hash_equals($currentSessionId, (string) $row->id);
            if ($isCurrent) {
                $hasCurrentInDb = true;
            }

            $parsed = UserAgentParser::parse($row->user_agent ? (string) $row->user_agent : null);

            $sessions[] = [
                'id' => (string) $row->id,
                'is_current' => $isCurrent,
                'ip_address' => $row->ip_address ? (string) $row->ip_address : null,
                'browser' => $parsed['browser'],
                'platform' => $parsed['platform'],
                'device_label' => $parsed['label'],
                'last_activity_at' => CarbonImmutable::createFromTimestampUTC((int) $row->last_activity)->toISOString(),
            ];
        }

        // Fallback for array/cookie test drivers where sessions are not persisted in the sessions table
        if (! $hasCurrentInDb && $currentSessionId !== '') {
            $parsed = UserAgentParser::parse($request->userAgent());
            array_unshift($sessions, [
                'id' => $currentSessionId,
                'is_current' => true,
                'ip_address' => $request->ip(),
                'browser' => $parsed['browser'],
                'platform' => $parsed['platform'],
                'device_label' => $parsed['label'],
                'last_activity_at' => now()->utc()->toISOString(),
            ]);
        }

        // Ensure current session is ordered first
        usort($sessions, static function (array $a, array $b): int {
            if ($a['is_current'] !== $b['is_current']) {
                return $a['is_current'] ? -1 : 1;
            }

            return strcmp((string) $b['last_activity_at'], (string) $a['last_activity_at']);
        });

        return $sessions;
    }

    /**
     * Revoke one specific session belonging to the user.
     */
    public function revokeSession(User $user, string $sessionId): bool
    {
        $table = (string) config('session.table', 'sessions');

        $deleted = DB::table($table)
            ->where('user_id', $user->id)
            ->where('id', $sessionId)
            ->delete();

        return $deleted > 0;
    }

    /**
     * Revoke all active sessions for the user EXCEPT the current session,
     * plus any non-current Sanctum personal access tokens.
     */
    public function revokeOtherSessions(User $user, string $currentSessionId): int
    {
        $table = (string) config('session.table', 'sessions');

        $deleted = DB::table($table)
            ->where('user_id', $user->id)
            ->where('id', '!=', $currentSessionId)
            ->delete();

        $currentToken = $user->currentAccessToken();
        if ($currentToken !== null && isset($currentToken->id)) {
            $user->tokens()->where('id', '!=', $currentToken->id)->delete();
        } else {
            $user->tokens()->delete();
        }

        return $deleted;
    }

    /**
     * Revoke ALL sessions and Sanctum tokens for the user (including current).
     */
    public function revokeAllSessions(User $user): int
    {
        $table = (string) config('session.table', 'sessions');

        $deleted = DB::table($table)
            ->where('user_id', $user->id)
            ->delete();

        $user->tokens()->delete();

        return $deleted;
    }
}
