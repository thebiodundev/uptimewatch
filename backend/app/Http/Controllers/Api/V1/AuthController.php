<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\VerifyMfaChallengeRequest;
use App\Http\Requests\Api\V1\VerifyRecoveryCodeRequest;
use App\Http\Resources\AdminUserResource;
use App\Models\AuthActivity;
use App\Models\User;
use App\Services\Security\AuthActivityService;
use App\Services\Security\MfaChallengeService;
use App\Services\Security\RecoveryCodeService;
use App\Services\Security\SecurityNotificationService;
use App\Services\Security\TotpService;
use App\Services\Security\UserAgentParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    // Pre-computed dummy bcrypt hash used for constant-time credential rejection when email does not exist
    private const DUMMY_HASH = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public function __construct(
        private readonly TotpService $totp,
        private readonly RecoveryCodeService $recoveryCodes,
        private readonly MfaChallengeService $challenges,
        private readonly AuthActivityService $activity,
        private readonly SecurityNotificationService $securityAlerts,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        if (! $request->hasSession()) {
            return response()->json([
                'message' => 'Stateful session is required for authentication.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $email = $request->normalizedEmail();
        $password = $request->string('password')->toString();
        $remember = $request->boolean('remember');

        /** @var ?User $user */
        $user = User::query()->where('email', $email)->first();
        $validPassword = $user !== null
            ? Hash::check($password, $user->password)
            : Hash::check($password, self::DUMMY_HASH) && false;

        if ($user === null || ! $validPassword) {
            $this->activity->record(AuthActivity::EVENT_LOGIN_FAILED, $user, $request);
            $this->checkFailedLoginSpike($request);

            return response()->json([
                'message' => 'Invalid email or password.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if ($user->hasMfaEnabled()) {
            $issued = $this->challenges->issue($user, $request, $remember);
            $this->activity->record(AuthActivity::EVENT_MFA_CHALLENGE_ISSUED, $user, $request);

            return response()->json([
                'message' => 'Multi-factor authentication verification required.',
                'mfa_required' => true,
                'challenge_token' => $issued['token'],
                'expires_in_seconds' => $issued['expires_in_seconds'],
            ]);
        }

        return $this->completeAuthenticatedLogin($user, $request, $remember, [
            'mfa_used' => false,
            'method' => 'password',
        ]);
    }

    public function verifyMfa(VerifyMfaChallengeRequest $request): JsonResponse
    {
        if (! $request->hasSession()) {
            return response()->json([
                'message' => 'Stateful session is required for MFA verification.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $code = $request->string('code')->toString();
        $challengeToken = $request->string('challenge_token')->toString();

        $result = $this->challenges->verifyAndConsume(
            $challengeToken,
            $request,
            function (User $user) use ($code): bool {
                if (! is_string($user->mfa_secret) || $user->mfa_secret === '') {
                    return false;
                }

                $acceptedWindow = $this->totp->verifyCode(
                    $user->mfa_secret,
                    $code,
                    $user->mfa_last_used_window,
                );

                if ($acceptedWindow === null) {
                    return false;
                }

                $user->update(['mfa_last_used_window' => $acceptedWindow]);

                return true;
            },
        );

        if ($result['status'] !== 'ok') {
            return $this->handleFailedChallenge($result, $request, 'totp');
        }

        /** @var User $user */
        $user = $result['user'];
        $remember = (bool) ($result['remember'] ?? false);

        $this->activity->record(AuthActivity::EVENT_MFA_VERIFIED, $user, $request);

        return $this->completeAuthenticatedLogin($user, $request, $remember, [
            'mfa_used' => true,
            'method' => 'totp',
        ]);
    }

    public function verifyRecoveryCode(VerifyRecoveryCodeRequest $request): JsonResponse
    {
        if (! $request->hasSession()) {
            return response()->json([
                'message' => 'Stateful session is required for recovery verification.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $recoveryCode = $request->string('recovery_code')->toString();
        $challengeToken = $request->string('challenge_token')->toString();

        $result = $this->challenges->verifyAndConsume(
            $challengeToken,
            $request,
            fn (User $user): bool => $this->recoveryCodes->consume($user, $recoveryCode),
        );

        if ($result['status'] !== 'ok') {
            return $this->handleFailedChallenge($result, $request, 'recovery_code');
        }

        /** @var User $user */
        $user = $result['user'];
        $remember = (bool) ($result['remember'] ?? false);
        $remaining = $this->recoveryCodes->remainingCount($user);

        $this->activity->record(AuthActivity::EVENT_RECOVERY_CODE_USED, $user, $request, [
            'remaining_recovery_codes' => $remaining,
        ]);

        $response = $this->completeAuthenticatedLogin($user, $request, $remember, [
            'mfa_used' => true,
            'method' => 'recovery_code',
            'remaining_recovery_codes' => $remaining,
        ]);

        $payload = $response->getData(true);
        $payload['message'] = 'Authenticated successfully using a recovery code.';
        $payload['remaining_recovery_codes'] = $remaining;

        return response()->json($payload, $response->getStatusCode());
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user instanceof User) {
            $this->activity->record(AuthActivity::EVENT_LOGOUT, $user, $request);
        }

        Auth::guard('web')->logout();
        Auth::forgetGuards();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => AdminUserResource::make($request->user())->resolve(),
        ]);
    }

    /**
     * @param  array<string, scalar|null>  $metadata
     */
    private function completeAuthenticatedLogin(
        User $user,
        Request $request,
        bool $remember,
        array $metadata,
    ): JsonResponse {
        $isNewDevice = $this->activity->isNewDeviceForUser($user, $request->userAgent());

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        $this->activity->record(AuthActivity::EVENT_LOGIN_SUCCEEDED, $user, $request, $metadata);

        if ($isNewDevice) {
            $parsed = UserAgentParser::parse($request->userAgent());
            $bucket = now()->utc()->format('YmdH').':'.substr($parsed['device_hash'], 0, 12);
            $this->securityAlerts->notify(
                securityEventType: SecurityNotificationService::TYPE_NEW_DEVICE,
                title: 'New Browser / Device Sign-In',
                summary: "Your administrator account signed in from a previously unseen browser/device: {$parsed['label']} (IP: {$request->ip()}).",
                dedupeBucketKey: $bucket,
            );
        }

        return response()->json([
            'message' => 'Authenticated successfully.',
            'mfa_required' => false,
            'user' => AdminUserResource::make($user->fresh())->resolve(),
        ]);
    }

    /**
     * @param  array{status: string, user?: User}  $result
     */
    private function handleFailedChallenge(array $result, Request $request, string $method): JsonResponse
    {
        $user = $result['user'] ?? null;

        if ($result['status'] === 'invalid_code') {
            $this->activity->record(AuthActivity::EVENT_MFA_FAILED, $user, $request, [
                'method' => $method,
            ]);
            $this->checkFailedLoginSpike($request);

            return response()->json([
                'message' => $method === 'recovery_code'
                    ? 'Invalid or already used recovery code.'
                    : 'Invalid or expired authenticator code.',
                'errors' => [
                    $method === 'recovery_code' ? 'recovery_code' : 'code' => [
                        $method === 'recovery_code'
                            ? 'Invalid or already used recovery code.'
                            : 'Invalid or expired authenticator code.',
                    ],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($result['status'] === 'expired') {
            return response()->json([
                'message' => 'Your MFA verification challenge has expired. Please sign in again.',
            ], Response::HTTP_GONE);
        }

        if ($result['status'] === 'too_many_attempts') {
            $this->activity->record(AuthActivity::EVENT_MFA_FAILED, $user, $request, [
                'method' => $method,
                'reason' => 'max_attempts_exceeded',
            ]);
            $this->checkFailedLoginSpike($request);

            return response()->json([
                'message' => 'Too many failed verification attempts. Please sign in again to start a new challenge.',
            ], Response::HTTP_TOO_MANY_REQUESTS);
        }

        return response()->json([
            'message' => 'Invalid or expired MFA verification session. Please sign in again.',
        ], Response::HTTP_UNAUTHORIZED);
    }

    private function checkFailedLoginSpike(Request $request): void
    {
        $recentFailures = $this->activity->recentFailedLoginsCount(15);
        if ($recentFailures >= 5) {
            $halfHourBucket = now()->utc()->format('YmdH').':'.(now()->utc()->minute >= 30 ? '1' : '0');
            $this->securityAlerts->notify(
                securityEventType: SecurityNotificationService::TYPE_FAILED_LOGINS,
                title: 'Suspicious Failed Sign-In Activity',
                summary: "{$recentFailures} failed sign-in or MFA verification attempts were detected in the last 15 minutes (latest IP: {$request->ip()}).",
                dedupeBucketKey: $halfHourBucket,
            );
        }
    }
}
