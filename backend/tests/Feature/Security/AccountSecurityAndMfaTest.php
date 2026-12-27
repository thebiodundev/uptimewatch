<?php

namespace Tests\Feature\Security;

use App\Mail\SecurityAlertMail;
use App\Models\AuthActivity;
use App\Models\MfaRecoveryCode;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Services\Notifications\SecretRedactor;
use App\Services\Security\TotpService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountSecurityAndMfaTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_EMAIL = 'admin@uptimewatch.test';

    private const ADMIN_PASSWORD = 'InitialStrongPassword!2026';

    private const STATEFUL_HEADERS = [
        'Origin' => 'http://localhost:5173',
        'Referer' => 'http://localhost:5173/login',
    ];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('session.driver', 'database');
        $this->withCredentials();

        $this->admin = User::factory()->create([
            'name' => 'Site Admin',
            'email' => self::ADMIN_EMAIL,
            'password' => self::ADMIN_PASSWORD,
        ]);
    }

    /**
     * Replay browser session cookie from the previous response (matching real browser behavior).
     *
     * @return array<string, string>
     */
    private function extractSessionCookies(\Illuminate\Testing\TestResponse $response): array
    {
        $cookies = [];
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getValue() !== null) {
                $cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $cookies;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_unauthenticated_requests_cannot_access_security_endpoints(): void
    {
        $this->getJson('/api/v1/security/mfa')->assertUnauthorized();
        $this->postJson('/api/v1/security/mfa/setup')->assertUnauthorized();
        $this->postJson('/api/v1/security/mfa/disable', [
            'current_password' => self::ADMIN_PASSWORD,
            'code' => '123456',
        ])->assertUnauthorized();
        $this->getJson('/api/v1/security/sessions')->assertUnauthorized();
        $this->getJson('/api/v1/security/activity')->assertUnauthorized();
        $this->putJson('/api/v1/security/password', [
            'current_password' => self::ADMIN_PASSWORD,
            'password' => 'NewVeryStrongPass!2026',
            'password_confirmation' => 'NewVeryStrongPass!2026',
        ])->assertUnauthorized();
    }

    public function test_mfa_enrollment_encrypts_secret_generates_local_qr_and_issues_hashed_recovery_codes_once(): void
    {
        Mail::fake();
        NotificationSetting::current()->update([
            'email_enabled' => true,
            'email_recipient' => 'security@uptimewatch.test',
            'security_notify_mfa_changes' => true,
        ]);

        Sanctum::actingAs($this->admin);

        // Initiate setup
        $setup = $this->postJson('/api/v1/security/mfa/setup')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['issuer', 'account_name', 'manual_key', 'qr_svg_data_uri'],
            ]);

        $qrUri = (string) $setup->json('data.qr_svg_data_uri');
        $manualKey = str_replace(' ', '', (string) $setup->json('data.manual_key'));

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $qrUri);
        $this->assertSame(32, strlen($manualKey));

        // Raw database column MUST be encrypted, not plaintext
        $rawPending = DB::table('users')->where('id', $this->admin->id)->value('mfa_pending_secret');
        $this->assertIsString($rawPending);
        $this->assertNotSame($manualKey, $rawPending);

        // Wrong code fails and leaves MFA disabled
        $this->postJson('/api/v1/security/mfa/confirm', ['code' => '000000'])
            ->assertUnprocessable();
        $this->assertFalse($this->admin->fresh()->hasMfaEnabled());

        // Valid TOTP activates MFA and returns 10 recovery codes ONCE
        $totp = app(TotpService::class);
        $validCode = $totp->currentCode($manualKey);

        $confirm = $this->postJson('/api/v1/security/mfa/confirm', ['code' => $validCode])
            ->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.remaining_recovery_codes', 10);

        $codes = $confirm->json('data.recovery_codes');
        $this->assertIsArray($codes);
        $this->assertCount(10, $codes);

        // Recovery codes stored ONLY as SHA-256 hashes (never plaintext)
        $storedHashes = MfaRecoveryCode::query()->where('user_id', $this->admin->id)->pluck('code_hash')->all();
        $this->assertCount(10, $storedHashes);
        foreach ($codes as $plainCode) {
            $this->assertNotContains($plainCode, $storedHashes);
        }

        // Normal authenticated endpoints NEVER expose secrets or recovery codes
        $meRes = $this->getJson('/api/v1/auth/me')->assertOk();
        $mfaRes = $this->getJson('/api/v1/security/mfa')->assertOk();
        $this->assertStringNotContainsString($manualKey, $meRes->getContent());
        $this->assertStringNotContainsString($manualKey, $mfaRes->getContent());
        $this->assertStringNotContainsString($codes[0], $mfaRes->getContent());

        Mail::assertSent(SecurityAlertMail::class, 1);
        $this->assertDatabaseHas('auth_activities', [
            'user_id' => $this->admin->id,
            'event_type' => AuthActivity::EVENT_MFA_ENABLED,
        ]);
    }

    public function test_mfa_two_step_login_prevents_bypass_replay_and_expired_challenges(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 15:00:00', 'UTC'));
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();

        $this->admin->update([
            'mfa_secret' => $secret,
            'mfa_confirmed_at' => now()->utc(),
            'mfa_last_used_window' => null,
        ]);

        // Step 1: Login returns MFA challenge, NOT authenticated session
        $step1 = $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', [
            'email' => self::ADMIN_EMAIL,
            'password' => self::ADMIN_PASSWORD,
        ]);

        $step1->assertOk()
            ->assertJsonPath('mfa_required', true)
            ->assertJsonMissingPath('user');

        $challengeToken = (string) $step1->json('challenge_token');
        $this->assertStringStartsWith('mfac_', $challengeToken);
        $cookies = $this->extractSessionCookies($step1);

        // Protected endpoints MUST reject access before MFA verification succeeds
        $this->withUnencryptedCookies($cookies)->withHeaders(self::STATEFUL_HEADERS)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->withUnencryptedCookies($cookies)->withHeaders(self::STATEFUL_HEADERS)->getJson('/api/v1/monitors')->assertUnauthorized();

        // A challenge presented from a DIFFERENT browser session MUST be rejected (401)
        $this->unencryptedCookies = [];
        $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/mfa/verify', [
            'challenge_token' => $challengeToken,
            'code' => $totp->currentCode($secret),
        ])->assertUnauthorized();

        // Invalid TOTP fails (422) and keeps user unauthenticated
        $this->withUnencryptedCookies($cookies)->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/mfa/verify', [
            'challenge_token' => $challengeToken,
            'code' => '000000',
        ])->assertUnprocessable();
        $this->withUnencryptedCookies($cookies)->withHeaders(self::STATEFUL_HEADERS)->getJson('/api/v1/auth/me')->assertUnauthorized();

        // Valid TOTP completes login
        $validCode = $totp->currentCode($secret);
        $verifyRes = $this->withUnencryptedCookies($cookies)->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/mfa/verify', [
            'challenge_token' => $challengeToken,
            'code' => $validCode,
        ])
            ->assertOk()
            ->assertJsonPath('user.email', self::ADMIN_EMAIL);

        $authedCookies = $this->extractSessionCookies($verifyRes);
        $this->withUnencryptedCookies($authedCookies)->withHeaders(self::STATEFUL_HEADERS)->getJson('/api/v1/auth/me')->assertOk();

        // Replaying the same consumed challenge token MUST fail
        $this->withUnencryptedCookies($authedCookies)->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/logout')->assertOk();
        $this->withUnencryptedCookies($cookies)->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/mfa/verify', [
            'challenge_token' => $challengeToken,
            'code' => $validCode,
        ])->assertUnauthorized();

        // Start a fresh challenge in the SAME 30-second window and try to REPLAY the same TOTP code
        $this->unencryptedCookies = [];
        $step1Again = $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', [
            'email' => self::ADMIN_EMAIL,
            'password' => self::ADMIN_PASSWORD,
        ])->assertOk();
        $secondChallenge = (string) $step1Again->json('challenge_token');
        $secondCookies = $this->extractSessionCookies($step1Again);

        $this->withUnencryptedCookies($secondCookies)->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/mfa/verify', [
            'challenge_token' => $secondChallenge,
            'code' => $validCode,
        ])->assertUnprocessable();

        // Advance past 5-minute challenge expiry -> 410 Gone
        Carbon::setTestNow(Carbon::parse('2026-12-27 15:06:00', 'UTC'));
        $nextCode = $totp->currentCode($secret);
        $this->withUnencryptedCookies($secondCookies)->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/mfa/verify', [
            'challenge_token' => $secondChallenge,
            'code' => $nextCode,
        ])->assertStatus(410);
    }

    public function test_recovery_code_login_single_use_regeneration_and_mfa_disable(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 16:00:00', 'UTC'));
        Mail::fake();
        NotificationSetting::current()->update([
            'email_enabled' => true,
            'email_recipient' => 'security@uptimewatch.test',
            'security_notify_mfa_changes' => true,
        ]);

        // Enroll MFA via authenticated flow
        Sanctum::actingAs($this->admin);
        $setup = $this->postJson('/api/v1/security/mfa/setup')->assertOk();
        $secret = str_replace(' ', '', (string) $setup->json('data.manual_key'));
        $totp = app(TotpService::class);
        $confirm = $this->postJson('/api/v1/security/mfa/confirm', [
            'code' => $totp->currentCode($secret),
        ])->assertOk();

        /** @var array<int, string> $recoveryCodes */
        $recoveryCodes = $confirm->json('data.recovery_codes');
        $firstRecovery = $recoveryCodes[0];
        $secondRecovery = $recoveryCodes[1];

        // Log in with password -> MFA challenge -> consume recovery code #1
        $this->app['auth']->forgetGuards();
        $step1 = $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', [
            'email' => self::ADMIN_EMAIL,
            'password' => self::ADMIN_PASSWORD,
        ])->assertOk();
        $challenge1 = (string) $step1->json('challenge_token');
        $cookies1 = $this->extractSessionCookies($step1);

        $recLoginRes = $this->withUnencryptedCookies($cookies1)->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/mfa/recovery', [
            'challenge_token' => $challenge1,
            'recovery_code' => $firstRecovery,
        ])
            ->assertOk()
            ->assertJsonPath('remaining_recovery_codes', 9);

        // Log out and attempt to REUSE recovery code #1 -> MUST fail
        $this->withUnencryptedCookies($this->extractSessionCookies($recLoginRes))
            ->withHeaders(self::STATEFUL_HEADERS)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $step2 = $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', [
            'email' => self::ADMIN_EMAIL,
            'password' => self::ADMIN_PASSWORD,
        ])->assertOk();
        $challenge2 = (string) $step2->json('challenge_token');
        $cookies2 = $this->extractSessionCookies($step2);

        $this->withUnencryptedCookies($cookies2)->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/mfa/recovery', [
            'challenge_token' => $challenge2,
            'recovery_code' => $firstRecovery,
        ])->assertUnprocessable();

        // Advance 60s, authenticate, and regenerate recovery codes (invalidating $secondRecovery)
        Carbon::setTestNow(Carbon::parse('2026-12-27 16:01:00', 'UTC'));
        Sanctum::actingAs($this->admin->fresh());

        $regen = $this->postJson('/api/v1/security/mfa/recovery-codes/regenerate', [
            'code' => $totp->currentCode($secret),
        ])
            ->assertOk()
            ->assertJsonPath('data.remaining_recovery_codes', 10);

        /** @var array<int, string> $newCodes */
        $newCodes = $regen->json('data.recovery_codes');
        $this->assertNotContains($secondRecovery, $newCodes);

        // Attempt to disable MFA with wrong password -> 422
        $this->postJson('/api/v1/security/mfa/disable', [
            'current_password' => 'WrongPassword!',
            'recovery_code' => $newCodes[0],
        ])->assertUnprocessable();

        // Attempt to disable MFA with invalidated old recovery code -> 422
        $this->postJson('/api/v1/security/mfa/disable', [
            'current_password' => self::ADMIN_PASSWORD,
            'recovery_code' => $secondRecovery,
        ])->assertUnprocessable();

        // Disable MFA with valid password + valid new recovery code -> 200
        $this->postJson('/api/v1/security/mfa/disable', [
            'current_password' => self::ADMIN_PASSWORD,
            'recovery_code' => $newCodes[0],
        ])
            ->assertOk()
            ->assertJsonPath('data.enabled', false);

        $this->assertFalse($this->admin->fresh()->hasMfaEnabled());
        $this->assertDatabaseCount('mfa_recovery_codes', 0);
        Mail::assertSent(SecurityAlertMail::class, 2); // enabled + disabled
    }

    public function test_session_management_password_change_and_activity_logging(): void
    {
        Mail::fake();
        NotificationSetting::current()->update([
            'email_enabled' => true,
            'email_recipient' => 'security@uptimewatch.test',
            'security_notify_password_changed' => true,
        ]);

        // Log in cleanly to obtain an active current session
        $loginRes = $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', [
            'email' => self::ADMIN_EMAIL,
            'password' => self::ADMIN_PASSWORD,
        ])->assertOk();
        $authedCookies = $this->extractSessionCookies($loginRes);

        // Insert another active session and one expired session in the sessions table
        DB::table('sessions')->insert([
            [
                'id' => 'other_active_session_001',
                'user_id' => $this->admin->id,
                'ip_address' => '203.0.113.55',
                'user_agent' => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/126.0',
                'payload' => base64_encode('a:0:{}'),
                'last_activity' => now()->utc()->subMinutes(5)->getTimestamp(),
            ],
            [
                'id' => 'other_active_session_002',
                'user_id' => $this->admin->id,
                'ip_address' => '198.51.100.12',
                'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0) Safari/604.1',
                'payload' => base64_encode('a:0:{}'),
                'last_activity' => now()->utc()->subMinutes(2)->getTimestamp(),
            ],
            [
                'id' => 'expired_session_999',
                'user_id' => $this->admin->id,
                'ip_address' => '198.51.100.99',
                'user_agent' => 'Mozilla/5.0 Chrome/120.0',
                'payload' => base64_encode('a:0:{}'),
                'last_activity' => now()->utc()->subHours(10)->getTimestamp(),
            ],
        ]);

        // Listing active sessions must NOT include expired_session_999
        $sessionsRes = $this->withUnencryptedCookies($authedCookies)
            ->withHeaders(self::STATEFUL_HEADERS)
            ->getJson('/api/v1/security/sessions')
            ->assertOk();
        $ids = collect($sessionsRes->json('data'))->pluck('id')->all();
        $this->assertContains('other_active_session_001', $ids);
        $this->assertContains('other_active_session_002', $ids);
        $this->assertNotContains('expired_session_999', $ids);

        $currentSession = collect($sessionsRes->json('data'))->firstWhere('is_current', true);
        $this->assertNotNull($currentSession);
        $currentSessionId = (string) $currentSession['id'];

        // Cannot revoke current session via single-session delete
        $this->withUnencryptedCookies($authedCookies)
            ->withHeaders(self::STATEFUL_HEADERS)
            ->deleteJson("/api/v1/security/sessions/{$currentSessionId}")
            ->assertUnprocessable();

        // Revoke single other session
        $this->withUnencryptedCookies($authedCookies)
            ->withHeaders(self::STATEFUL_HEADERS)
            ->deleteJson('/api/v1/security/sessions/other_active_session_001')
            ->assertOk();
        $this->assertDatabaseMissing('sessions', ['id' => 'other_active_session_001']);

        // Password change rejects weak password and invalidates remaining other sessions on success
        $this->withUnencryptedCookies($authedCookies)->withHeaders(self::STATEFUL_HEADERS)->putJson('/api/v1/security/password', [
            'current_password' => self::ADMIN_PASSWORD,
            'password' => 'weak',
            'password_confirmation' => 'weak',
        ])->assertUnprocessable();

        $newPassword = 'RotatedUltraStrongPass#2027';
        $pwRes = $this->withUnencryptedCookies($authedCookies)->withHeaders(self::STATEFUL_HEADERS)->putJson('/api/v1/security/password', [
            'current_password' => self::ADMIN_PASSWORD,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])
            ->assertOk()
            ->assertJsonPath('revoked_other_sessions', 2);

        $afterPwCookies = $this->extractSessionCookies($pwRes);
        $this->assertTrue(Hash::check($newPassword, $this->admin->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'other_active_session_002']);
        // Current session stays authenticated!
        $this->withUnencryptedCookies($afterPwCookies)->withHeaders(self::STATEFUL_HEADERS)->getJson('/api/v1/auth/me')->assertOk();
        Mail::assertSent(SecurityAlertMail::class, 1);

        // Activity endpoint lists events without exposing password or secrets
        $activityRes = $this->withUnencryptedCookies($afterPwCookies)
            ->withHeaders(self::STATEFUL_HEADERS)
            ->getJson('/api/v1/security/activity?event_type=password_changed')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->assertStringNotContainsString($newPassword, $activityRes->getContent());
        $this->assertStringNotContainsString(self::ADMIN_PASSWORD, $activityRes->getContent());
    }

    public function test_mfa_verify_rate_limiting_and_secret_redaction(): void
    {
        RateLimiter::clear('mfa-ip:127.0.0.1');
        $fakeToken = 'mfac_'.str_repeat('c', 64);

        for ($i = 0; $i < 6; $i++) {
            $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/mfa/verify', [
                'challenge_token' => $fakeToken,
                'code' => '123456',
            ])->assertUnauthorized();
        }

        $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/mfa/verify', [
            'challenge_token' => $fakeToken,
            'code' => '123456',
        ])->assertStatus(429);

        $redacted = SecretRedactor::sanitize('Failed parsing otpauth://totp/UptimeWatch:admin@example.com?secret=JBSWY3DPEHPK3PXP&issuer=UptimeWatch');
        $this->assertNotNull($redacted);
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', $redacted);
    }
}
