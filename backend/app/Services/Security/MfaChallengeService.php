<?php

namespace App\Services\Security;

use App\Models\MfaChallenge;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MfaChallengeService
{
    /**
     * Issue a short-lived (5 min), single-use, session-bound server-side MFA challenge.
     * Invalidates any prior unconsumed challenges for the same session.
     *
     * @return array{token: string, expires_in_seconds: int, challenge: MfaChallenge}
     */
    public function issue(User $user, Request $request, bool $remember): array
    {
        $sessionId = $request->session()->getId();
        $plainToken = 'mfac_'.bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $now = now()->utc();
        $expiresAt = $now->copy()->addSeconds(MfaChallenge::LIFETIME_SECONDS);

        $challenge = DB::transaction(static function () use (
            $user,
            $sessionId,
            $tokenHash,
            $remember,
            $request,
            $now,
            $expiresAt,
        ): MfaChallenge {
            // Invalidate previous active challenges bound to this session
            MfaChallenge::query()
                ->where('session_id', $sessionId)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => $now]);

            // Opportunistic cleanup of old expired challenges (> 24h)
            MfaChallenge::query()
                ->where('expires_at', '<', $now->copy()->subDay())
                ->delete();

            return MfaChallenge::query()->create([
                'user_id' => $user->id,
                'challenge_token_hash' => $tokenHash,
                'session_id' => $sessionId,
                'remember' => $remember,
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) ($request->userAgent() ?? ''), 0, 512) ?: null,
                'attempts' => 0,
                'expires_at' => $expiresAt,
                'consumed_at' => null,
                'created_at' => $now,
            ]);
        });

        // Persist a non-sensitive marker in the session so Laravel always sets/retains the same session ID across Step 1 -> Step 2
        $request->session()->put('mfa_challenge_id', $challenge->id);

        return [
            'token' => $plainToken,
            'expires_in_seconds' => MfaChallenge::LIFETIME_SECONDS,
            'challenge' => $challenge,
        ];
    }

    /**
     * Atomically validate a challenge token bound to the current session and execute a verification callback.
     *
     * @param  callable(User, MfaChallenge): bool  $verifier
     * @return array{
     *     status: 'ok'|'invalid_challenge'|'expired'|'too_many_attempts'|'invalid_code',
     *     user?: User,
     *     remember?: bool,
     *     challenge?: MfaChallenge
     * }
     */
    public function verifyAndConsume(
        string $plainToken,
        Request $request,
        callable $verifier,
    ): array {
        if (! str_starts_with($plainToken, 'mfac_') || strlen($plainToken) < 32) {
            return ['status' => 'invalid_challenge'];
        }

        $sessionId = $request->session()->getId();
        $tokenHash = hash('sha256', $plainToken);

        return DB::transaction(static function () use ($tokenHash, $sessionId, $verifier): array {
            /** @var ?MfaChallenge $challenge */
            $challenge = MfaChallenge::query()
                ->with('user')
                ->where('challenge_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if ($challenge === null || ! hash_equals($challenge->challenge_token_hash, $tokenHash)) {
                return ['status' => 'invalid_challenge'];
            }

            if (! hash_equals($challenge->session_id, $sessionId)) {
                return ['status' => 'invalid_challenge'];
            }

            if ($challenge->isConsumed()) {
                return ['status' => 'invalid_challenge'];
            }

            if ($challenge->isExpired()) {
                $challenge->update(['consumed_at' => now()->utc()]);

                return ['status' => 'expired'];
            }

            if ($challenge->attempts >= MfaChallenge::MAX_ATTEMPTS) {
                $challenge->update(['consumed_at' => now()->utc()]);

                return ['status' => 'too_many_attempts'];
            }

            $user = $challenge->user;
            if ($user === null || ! $user->hasMfaEnabled()) {
                $challenge->update(['consumed_at' => now()->utc()]);

                return ['status' => 'invalid_challenge'];
            }

            $verified = $verifier($user, $challenge);
            if (! $verified) {
                $nextAttempts = $challenge->attempts + 1;
                $updates = ['attempts' => $nextAttempts];
                if ($nextAttempts >= MfaChallenge::MAX_ATTEMPTS) {
                    $updates['consumed_at'] = now()->utc();
                }
                $challenge->update($updates);

                return [
                    'status' => $nextAttempts >= MfaChallenge::MAX_ATTEMPTS
                        ? 'too_many_attempts'
                        : 'invalid_code',
                    'user' => $user,
                ];
            }

            $challenge->update(['consumed_at' => now()->utc()]);

            return [
                'status' => 'ok',
                'user' => $user,
                'remember' => $challenge->remember,
                'challenge' => $challenge,
            ];
        });
    }
}
