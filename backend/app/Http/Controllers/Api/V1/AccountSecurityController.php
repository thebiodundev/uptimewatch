<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ChangePasswordRequest;
use App\Http\Requests\Api\V1\ConfirmMfaSetupRequest;
use App\Http\Requests\Api\V1\DisableMfaRequest;
use App\Http\Requests\Api\V1\UpdateSecurityNotificationsRequest;
use App\Http\Resources\AuthActivityResource;
use App\Models\AuthActivity;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Services\Security\AuthActivityService;
use App\Services\Security\RecoveryCodeService;
use App\Services\Security\SecurityNotificationService;
use App\Services\Security\SessionManagementService;
use App\Services\Security\TotpService;
use App\Services\Security\UserAgentParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AccountSecurityController extends Controller
{
    public function __construct(
        private readonly TotpService $totp,
        private readonly RecoveryCodeService $recoveryCodes,
        private readonly SessionManagementService $sessions,
        private readonly AuthActivityService $activity,
        private readonly SecurityNotificationService $securityAlerts,
    ) {}

    public function mfaStatus(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'enabled' => $user->hasMfaEnabled(),
                'confirmed_at' => $user->mfa_confirmed_at?->utc()->toISOString(),
                'has_pending_setup' => ! $user->hasMfaEnabled() && is_string($user->mfa_pending_secret) && $user->mfa_pending_secret !== '',
                'remaining_recovery_codes' => $user->hasMfaEnabled()
                    ? $this->recoveryCodes->remainingCount($user)
                    : 0,
            ],
        ]);
    }

    public function startMfaSetup(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasMfaEnabled()) {
            return response()->json([
                'message' => 'Multi-factor authentication is already enabled on this account.',
            ], Response::HTTP_CONFLICT);
        }

        $secret = $this->totp->generateSecret();
        $user->update([
            'mfa_pending_secret' => $secret,
        ]);

        $issuer = (string) config('app.name', 'UptimeWatch');

        return response()->json([
            'message' => 'Authenticator setup initialized. Scan the QR code and verify with a 6-digit code.',
            'data' => [
                'issuer' => $issuer,
                'account_name' => $user->email,
                'manual_key' => $this->totp->formatManualKey($secret),
                'qr_svg_data_uri' => $this->totp->generateQrSvgDataUri($issuer, $user->email, $secret),
            ],
        ]);
    }

    public function cancelMfaSetup(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->update([
            'mfa_pending_secret' => null,
        ]);

        return response()->json([
            'message' => 'Pending MFA setup cancelled.',
        ]);
    }

    public function confirmMfaSetup(ConfirmMfaSetupRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasMfaEnabled()) {
            return response()->json([
                'message' => 'Multi-factor authentication is already enabled.',
            ], Response::HTTP_CONFLICT);
        }

        $pendingSecret = $user->mfa_pending_secret;
        if (! is_string($pendingSecret) || $pendingSecret === '') {
            return response()->json([
                'message' => 'No pending authenticator setup found. Please start MFA setup first.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $code = $request->string('code')->toString();
        $acceptedWindow = $this->totp->verifyCode($pendingSecret, $code);

        if ($acceptedWindow === null) {
            $this->activity->record(AuthActivity::EVENT_MFA_FAILED, $user, $request, [
                'context' => 'enrollment_confirmation',
            ]);

            return response()->json([
                'message' => 'The verification code is invalid or expired. Check your authenticator app clock and try again.',
                'errors' => [
                    'code' => ['The verification code is invalid or expired.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->update([
            'mfa_secret' => $pendingSecret,
            'mfa_pending_secret' => null,
            'mfa_confirmed_at' => now()->utc(),
            'mfa_last_used_window' => $acceptedWindow,
        ]);

        $plainRecoveryCodes = $this->recoveryCodes->generateForUser($user);

        $this->activity->record(AuthActivity::EVENT_MFA_ENABLED, $user, $request);

        $parsed = UserAgentParser::parse($request->userAgent());
        $this->securityAlerts->notify(
            securityEventType: SecurityNotificationService::TYPE_MFA_ENABLED,
            title: 'Multi-Factor Authentication Enabled',
            summary: "TOTP authenticator MFA was enabled on your administrator account from {$parsed['label']} (IP: {$request->ip()}).",
            dedupeBucketKey: 'mfa_enabled:'.now()->utc()->format('YmdHi'),
        );

        return response()->json([
            'message' => 'Multi-factor authentication is now active. Save your recovery codes immediately.',
            'data' => [
                'enabled' => true,
                'confirmed_at' => $user->mfa_confirmed_at?->utc()->toISOString(),
                'remaining_recovery_codes' => count($plainRecoveryCodes),
                'recovery_codes' => $plainRecoveryCodes,
            ],
        ]);
    }

    public function regenerateRecoveryCodes(ConfirmMfaSetupRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasMfaEnabled() || ! is_string($user->mfa_secret)) {
            return response()->json([
                'message' => 'Enable multi-factor authentication before regenerating recovery codes.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $code = $request->string('code')->toString();
        $acceptedWindow = $this->totp->verifyCode($user->mfa_secret, $code, $user->mfa_last_used_window);

        if ($acceptedWindow === null) {
            $this->activity->record(AuthActivity::EVENT_MFA_FAILED, $user, $request, [
                'context' => 'recovery_code_regeneration',
            ]);

            return response()->json([
                'message' => 'Invalid or recently used authenticator code. Wait for the next 6-digit code and try again.',
                'errors' => [
                    'code' => ['Invalid or recently used authenticator code.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->update(['mfa_last_used_window' => $acceptedWindow]);

        $plainRecoveryCodes = $this->recoveryCodes->generateForUser($user);

        $this->activity->record(AuthActivity::EVENT_RECOVERY_CODES_REGENERATED, $user, $request, [
            'remaining_recovery_codes' => count($plainRecoveryCodes),
        ]);

        return response()->json([
            'message' => 'New recovery codes generated. Previous recovery codes have been invalidated.',
            'data' => [
                'remaining_recovery_codes' => count($plainRecoveryCodes),
                'recovery_codes' => $plainRecoveryCodes,
            ],
        ]);
    }

    public function disableMfa(DisableMfaRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasMfaEnabled() || ! is_string($user->mfa_secret)) {
            return response()->json([
                'message' => 'Multi-factor authentication is not currently enabled.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (! Hash::check($request->string('current_password')->toString(), $user->password)) {
            return response()->json([
                'message' => 'The provided current password is incorrect.',
                'errors' => [
                    'current_password' => ['The current password is incorrect.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $code = $request->input('code');
        $recoveryCode = $request->input('recovery_code');
        $verified = false;
        $method = 'totp';

        if (is_string($code) && $code !== '') {
            $acceptedWindow = $this->totp->verifyCode($user->mfa_secret, $code, $user->mfa_last_used_window);
            if ($acceptedWindow !== null) {
                $verified = true;
            }
        } elseif (is_string($recoveryCode) && $recoveryCode !== '') {
            $method = 'recovery_code';
            $verified = $this->recoveryCodes->consume($user, $recoveryCode);
        }

        if (! $verified) {
            $this->activity->record(AuthActivity::EVENT_MFA_FAILED, $user, $request, [
                'context' => 'disable_mfa',
            ]);

            return response()->json([
                'message' => 'The authenticator code or recovery code is invalid.',
                'errors' => [
                    $method === 'totp' ? 'code' : 'recovery_code' => [
                        'The verification code is invalid or already used.',
                    ],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->update([
            'mfa_secret' => null,
            'mfa_pending_secret' => null,
            'mfa_confirmed_at' => null,
            'mfa_last_used_window' => null,
        ]);

        $this->recoveryCodes->deleteAllForUser($user);
        $this->activity->record(AuthActivity::EVENT_MFA_DISABLED, $user, $request, [
            'method' => $method,
        ]);

        $parsed = UserAgentParser::parse($request->userAgent());
        $this->securityAlerts->notify(
            securityEventType: SecurityNotificationService::TYPE_MFA_DISABLED,
            title: 'Multi-Factor Authentication Disabled',
            summary: "TOTP authenticator MFA was disabled on your administrator account from {$parsed['label']} (IP: {$request->ip()}).",
            dedupeBucketKey: 'mfa_disabled:'.now()->utc()->format('YmdHi'),
        );

        return response()->json([
            'message' => 'Multi-factor authentication has been disabled.',
            'data' => [
                'enabled' => false,
                'confirmed_at' => null,
                'has_pending_setup' => false,
                'remaining_recovery_codes' => 0,
            ],
        ]);
    }

    public function sessions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $this->sessions->listActiveSessions($user, $request),
        ]);
    }

    public function revokeSession(Request $request, string $sessionId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentId = $request->hasSession() ? $request->session()->getId() : '';

        if ($currentId !== '' && hash_equals($currentId, $sessionId)) {
            return response()->json([
                'message' => 'Cannot revoke your current session here. Use Sign Out or Revoke All Sessions instead.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $revoked = $this->sessions->revokeSession($user, $sessionId);
        if (! $revoked) {
            return response()->json([
                'message' => 'Session not found or already expired.',
            ], Response::HTTP_NOT_FOUND);
        }

        $this->activity->record(AuthActivity::EVENT_SESSION_REVOKED, $user, $request, [
            'scope' => 'single',
        ]);

        return response()->json([
            'message' => 'Session revoked successfully.',
        ]);
    }

    public function revokeOtherSessions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentId = $request->hasSession() ? $request->session()->getId() : '';

        $count = $this->sessions->revokeOtherSessions($user, $currentId);

        $this->activity->record(AuthActivity::EVENT_SESSION_REVOKED, $user, $request, [
            'scope' => 'other_sessions',
            'revoked_count' => $count,
        ]);

        return response()->json([
            'message' => $count > 0
                ? "Signed out {$count} other active ".($count === 1 ? 'session' : 'sessions').'.'
                : 'No other active sessions were found.',
            'revoked_count' => $count,
        ]);
    }

    public function revokeAllSessions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $count = $this->sessions->revokeAllSessions($user);

        $this->activity->record(AuthActivity::EVENT_SESSION_REVOKED, $user, $request, [
            'scope' => 'all_sessions',
            'revoked_count' => $count,
        ]);
        $this->activity->record(AuthActivity::EVENT_LOGOUT, $user, $request, [
            'reason' => 'revoke_all_sessions',
        ]);

        Auth::guard('web')->logout();
        Auth::forgetGuards();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json([
            'message' => 'All active sessions have been revoked. Please sign in again.',
            'revoked_count' => $count,
        ]);
    }

    public function activity(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));
        $eventType = trim((string) $request->query('event_type', 'all'));

        $query = AuthActivity::query()
            ->where(static function ($sub) use ($user): void {
                $sub->where('user_id', $user->id)
                    ->orWhereNull('user_id');
            })
            ->latest('created_at')
            ->latest('id');

        if ($eventType !== '' && $eventType !== 'all') {
            if ($eventType === 'mfa') {
                $query->whereIn('event_type', [
                    AuthActivity::EVENT_MFA_CHALLENGE_ISSUED,
                    AuthActivity::EVENT_MFA_VERIFIED,
                    AuthActivity::EVENT_MFA_FAILED,
                    AuthActivity::EVENT_MFA_ENABLED,
                    AuthActivity::EVENT_MFA_DISABLED,
                    AuthActivity::EVENT_RECOVERY_CODE_USED,
                    AuthActivity::EVENT_RECOVERY_CODES_REGENERATED,
                ]);
            } elseif (in_array($eventType, AuthActivity::allEventTypes(), true)) {
                $query->where('event_type', $eventType);
            }
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => AuthActivityResource::collection($paginator->items())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($request->string('current_password')->toString(), $user->password)) {
            return response()->json([
                'message' => 'The provided current password is incorrect.',
                'errors' => [
                    'current_password' => ['The current password is incorrect.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->forceFill([
            'password' => $request->string('password')->toString(),
            'remember_token' => Str::random(60),
        ])->save();

        $currentId = $request->hasSession() ? $request->session()->getId() : '';
        $revokedOthers = $this->sessions->revokeOtherSessions($user, $currentId);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $this->activity->record(AuthActivity::EVENT_PASSWORD_CHANGED, $user, $request, [
            'revoked_other_sessions' => $revokedOthers,
        ]);

        $parsed = UserAgentParser::parse($request->userAgent());
        $this->securityAlerts->notify(
            securityEventType: SecurityNotificationService::TYPE_PASSWORD_CHANGED,
            title: 'Administrator Password Changed',
            summary: "Your UptimeWatch administrator password was changed from {$parsed['label']} (IP: {$request->ip()}). Other active sessions were invalidated.",
            dedupeBucketKey: 'password_changed:'.now()->utc()->format('YmdHi'),
        );

        return response()->json([
            'message' => 'Password updated successfully. Other active sessions have been signed out.',
            'revoked_other_sessions' => $revokedOthers,
        ]);
    }

    public function securityNotifications(): JsonResponse
    {
        $setting = NotificationSetting::current();

        return response()->json([
            'data' => [
                'security_notify_new_device' => (bool) $setting->security_notify_new_device,
                'security_notify_failed_logins' => (bool) $setting->security_notify_failed_logins,
                'security_notify_mfa_changes' => (bool) $setting->security_notify_mfa_changes,
                'security_notify_password_changed' => (bool) $setting->security_notify_password_changed,
                'email_channel_active' => $setting->hasActiveEmailChannel(),
                'telegram_channel_active' => $setting->hasActiveTelegramChannel(),
            ],
        ]);
    }

    public function updateSecurityNotifications(UpdateSecurityNotificationsRequest $request): JsonResponse
    {
        $setting = NotificationSetting::current();
        $validated = $request->validated();

        $setting->update([
            'security_notify_new_device' => (bool) $validated['security_notify_new_device'],
            'security_notify_failed_logins' => (bool) $validated['security_notify_failed_logins'],
            'security_notify_mfa_changes' => (bool) $validated['security_notify_mfa_changes'],
            'security_notify_password_changed' => (bool) $validated['security_notify_password_changed'],
        ]);

        $fresh = $setting->fresh();

        return response()->json([
            'message' => 'Security notification preferences saved.',
            'data' => [
                'security_notify_new_device' => (bool) $fresh->security_notify_new_device,
                'security_notify_failed_logins' => (bool) $fresh->security_notify_failed_logins,
                'security_notify_mfa_changes' => (bool) $fresh->security_notify_mfa_changes,
                'security_notify_password_changed' => (bool) $fresh->security_notify_password_changed,
                'email_channel_active' => $fresh->hasActiveEmailChannel(),
                'telegram_channel_active' => $fresh->hasActiveTelegramChannel(),
            ],
        ]);
    }
}
