<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const STATEFUL_HEADERS = [
        'Origin' => 'http://localhost:5173',
        'Referer' => 'http://localhost:5173/login',
        'Accept' => 'application/json',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear(md5('loginadmin@example.com|127.0.0.1'));
    }

    public function test_csrf_cookie_endpoint_sets_xsrf_token_cookie(): void
    {
        $response = $this->withHeaders(self::STATEFUL_HEADERS)->get('/sanctum/csrf-cookie');

        $response
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN');
    }

    public function test_successful_login_authenticates_admin_and_regenerates_session(): void
    {
        $admin = User::factory()->create([
            'name' => 'Site Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('StrongPass123!'),
        ]);

        $this->withHeaders(self::STATEFUL_HEADERS)->get('/sanctum/csrf-cookie');
        $initialSessionId = session()->getId();

        $response = $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', [
            'email' => 'ADMIN@example.com',
            'password' => 'StrongPass123!',
            'remember' => true,
        ]);

        $response
            ->assertOk()
            ->assertJson([
                'message' => 'Authenticated successfully.',
                'user' => [
                    'id' => $admin->id,
                    'name' => 'Site Admin',
                    'email' => 'admin@example.com',
                ],
            ]);

        $userPayload = $response->json('user');
        $this->assertIsArray($userPayload);
        $this->assertSame(['id', 'name', 'email', 'created_at'], array_keys($userPayload));
        $this->assertArrayNotHasKey('password', $userPayload);
        $this->assertArrayNotHasKey('remember_token', $userPayload);

        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertNotSame($initialSessionId, session()->getId());
        $this->assertNotNull($admin->fresh()->remember_token);
    }

    public function test_invalid_credentials_return_unauthorized(): void
    {
        User::factory()->create([
            'email' => 'admin@example.com',
            'password' => Hash::make('CorrectPass123!'),
        ]);

        $response = $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', [
            'email' => 'admin@example.com',
            'password' => 'WrongPassword123!',
        ]);

        $response
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => 'Invalid email or password.',
            ]);

        $this->assertGuest('web');
    }

    public function test_missing_or_malformed_credentials_return_validation_errors(): void
    {
        $missingResponse = $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', []);

        $missingResponse
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);

        $malformedResponse = $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', [
            'email' => 'not-an-email',
            'password' => '',
        ]);

        $malformedResponse
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_unauthenticated_access_to_protected_endpoints_is_rejected(): void
    {
        $this->withHeaders(self::STATEFUL_HEADERS)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);

        $this->withHeaders(self::STATEFUL_HEADERS)
            ->postJson('/api/v1/auth/logout')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_authenticated_access_to_me_returns_safe_admin_payload(): void
    {
        $admin = User::factory()->create([
            'name' => 'Site Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('StrongPass123!'),
        ]);

        $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', [
            'email' => 'admin@example.com',
            'password' => 'StrongPass123!',
        ])->assertOk();

        $meResponse = $this->withHeaders(self::STATEFUL_HEADERS)->getJson('/api/v1/auth/me');

        $meResponse
            ->assertOk()
            ->assertJson([
                'user' => [
                    'id' => $admin->id,
                    'name' => 'Site Admin',
                    'email' => 'admin@example.com',
                ],
            ]);

        $this->assertSame(['id', 'name', 'email', 'created_at'], array_keys($meResponse->json('user')));
    }

    public function test_successful_logout_invalidates_session(): void
    {
        User::factory()->create([
            'email' => 'admin@example.com',
            'password' => Hash::make('StrongPass123!'),
        ]);

        $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', [
            'email' => 'admin@example.com',
            'password' => 'StrongPass123!',
        ])->assertOk();

        $authenticatedSessionId = session()->getId();

        $logoutResponse = $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/logout');

        $logoutResponse
            ->assertOk()
            ->assertExactJson([
                'message' => 'Logged out successfully.',
            ]);

        $this->assertGuest('web');
        $this->assertNotSame($authenticatedSessionId, session()->getId());

        $this->withHeaders(self::STATEFUL_HEADERS)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_login_is_rate_limited_after_repeated_attempts(): void
    {
        User::factory()->create([
            'email' => 'throttle-admin@example.com',
            'password' => Hash::make('CorrectPass123!'),
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', [
                'email' => 'throttle-admin@example.com',
                'password' => 'WrongPassword!',
            ])->assertUnauthorized();
        }

        $throttledResponse = $this->withHeaders(self::STATEFUL_HEADERS)->postJson('/api/v1/auth/login', [
            'email' => 'throttle-admin@example.com',
            'password' => 'WrongPassword!',
        ]);

        $throttledResponse
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertExactJson([
                'message' => 'Too many login attempts. Please try again later.',
            ]);
    }

    public function test_public_registration_endpoints_do_not_exist(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Attacker',
            'email' => 'attacker@example.com',
            'password' => 'Password123!',
        ])->assertNotFound();

        $this->post('/register', [
            'name' => 'Attacker',
            'email' => 'attacker@example.com',
            'password' => 'Password123!',
        ])->assertNotFound();
    }
}
