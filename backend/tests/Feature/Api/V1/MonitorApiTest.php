<?php

namespace Tests\Feature\Api\V1;

use App\Models\Monitor;
use App\Models\User;
use App\Services\Monitoring\DnsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MonitorApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
    }

    public function test_unauthenticated_requests_to_all_monitor_endpoints_are_rejected(): void
    {
        $monitor = Monitor::factory()->create();

        $this->getJson('/api/v1/monitors')->assertUnauthorized();
        $this->postJson('/api/v1/monitors', [
            'name' => 'Example',
            'url' => 'https://example.com',
        ])->assertUnauthorized();
        $this->getJson("/api/v1/monitors/{$monitor->id}")->assertUnauthorized();
        $this->putJson("/api/v1/monitors/{$monitor->id}", [
            'name' => 'Updated',
            'url' => 'https://example.com',
            'check_interval' => 5,
            'timeout' => 15,
            'expected_status_codes' => ['200-399'],
        ])->assertUnauthorized();
        $this->deleteJson("/api/v1/monitors/{$monitor->id}")->assertUnauthorized();
        $this->patchJson("/api/v1/monitors/{$monitor->id}/pause")->assertUnauthorized();
        $this->patchJson("/api/v1/monitors/{$monitor->id}/resume")->assertUnauthorized();
    }

    public function test_administrator_can_create_monitor_with_defaults_and_custom_values(): void
    {
        $defaultResponse = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/monitors', [
            'name' => 'Marketing Site',
            'url' => 'https://example.com',
        ]);

        $defaultResponse
            ->assertCreated()
            ->assertJson([
                'message' => 'Monitor created successfully.',
                'data' => [
                    'name' => 'Marketing Site',
                    'url' => 'https://example.com',
                    'description' => null,
                    'check_interval' => 5,
                    'timeout' => 15,
                    'expected_status_codes' => ['200-399'],
                    'is_active' => true,
                ],
            ]);

        $customResponse = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/monitors', [
            'name' => 'Status API',
            'url' => 'https://status.example.org:443/health',
            'description' => 'Primary API health endpoint',
            'check_interval' => 1,
            'timeout' => 30,
            'expected_status_codes' => ['200', '204', '301-302'],
        ]);

        $customResponse
            ->assertCreated()
            ->assertJson([
                'data' => [
                    'name' => 'Status API',
                    'url' => 'https://status.example.org:443/health',
                    'description' => 'Primary API health endpoint',
                    'check_interval' => 1,
                    'timeout' => 30,
                    'expected_status_codes' => ['200', '204', '301-302'],
                    'is_active' => true,
                ],
            ]);

        $this->assertDatabaseCount('monitors', 2);
    }

    public function test_administrator_can_list_paginate_search_and_filter_monitors(): void
    {
        Monitor::factory()->create([
            'name' => 'Alpha Storefront',
            'url' => 'https://shop.alpha-example.com',
            'is_active' => true,
        ]);
        Monitor::factory()->create([
            'name' => 'Beta Docs',
            'url' => 'https://docs.beta-example.com',
            'is_active' => true,
        ]);
        Monitor::factory()->paused()->create([
            'name' => 'Gamma Legacy',
            'url' => 'https://legacy.gamma-example.com',
        ]);

        $paginated = $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/monitors?per_page=2&page=1');

        $paginated
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJson([
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 2,
                    'per_page' => 2,
                    'total' => 3,
                    'total_monitors' => 3,
                    'active_monitors' => 2,
                    'paused_monitors' => 1,
                ],
            ]);

        $searchByName = $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/monitors?search=Alpha');
        $searchByName->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('Alpha Storefront', $searchByName->json('data.0.name'));

        $searchByUrl = $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/monitors?search=beta-example.com');
        $searchByUrl->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('Beta Docs', $searchByUrl->json('data.0.name'));

        $activeOnly = $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/monitors?status=active');
        $activeOnly->assertOk()->assertJsonCount(2, 'data');

        $pausedOnly = $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/monitors?status=paused');
        $pausedOnly->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('Gamma Legacy', $pausedOnly->json('data.0.name'));
    }

    public function test_administrator_can_view_update_pause_resume_and_delete_monitor(): void
    {
        $monitor = Monitor::factory()->create([
            'name' => 'Initial Site',
            'url' => 'https://initial.example.com',
            'check_interval' => 5,
            'timeout' => 15,
            'expected_status_codes' => ['200-399'],
            'is_active' => true,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/monitors/{$monitor->id}")
            ->assertOk()
            ->assertJson([
                'data' => [
                    'id' => $monitor->id,
                    'name' => 'Initial Site',
                ],
            ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/monitors/{$monitor->id}", [
                'name' => 'Updated Site',
                'url' => 'https://updated.example.com',
                'description' => 'Updated description',
                'check_interval' => 10,
                'timeout' => 20,
                'expected_status_codes' => ['200-299'],
            ])
            ->assertOk()
            ->assertJson([
                'message' => 'Monitor updated successfully.',
                'data' => [
                    'name' => 'Updated Site',
                    'url' => 'https://updated.example.com',
                    'description' => 'Updated description',
                    'check_interval' => 10,
                    'timeout' => 20,
                    'expected_status_codes' => ['200-299'],
                ],
            ]);

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/v1/monitors/{$monitor->id}/pause")
            ->assertOk()
            ->assertJson([
                'message' => 'Monitor paused successfully.',
                'data' => ['is_active' => false],
            ]);

        $this->assertFalse($monitor->fresh()->is_active);

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/v1/monitors/{$monitor->id}/resume")
            ->assertOk()
            ->assertJson([
                'message' => 'Monitor resumed successfully.',
                'data' => ['is_active' => true],
            ]);

        $this->assertTrue($monitor->fresh()->is_active);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v1/monitors/{$monitor->id}")
            ->assertOk()
            ->assertExactJson(['message' => 'Monitor deleted successfully.']);

        $this->assertSoftDeleted('monitors', ['id' => $monitor->id]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/monitors/{$monitor->id}")
            ->assertNotFound();
    }

    public function test_returns_not_found_for_missing_monitor_id(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/monitors/999999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);
    }

    public function test_validation_rejects_invalid_monitor_fields(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/monitors', [
            'name' => '',
            'url' => 'not-a-url',
            'check_interval' => 0,
            'timeout' => 120,
            'expected_status_codes' => ['500-200'],
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'name',
                'url',
                'check_interval',
                'timeout',
                'expected_status_codes',
            ]);

        $aboveMaxInterval = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/monitors', [
            'name' => 'Too Slow',
            'url' => 'https://example.com',
            'check_interval' => 61,
            'timeout' => 15,
            'expected_status_codes' => ['200-399'],
        ]);

        $aboveMaxInterval
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_interval']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unsafeUrlProvider(): array
    {
        return [
            'ftp scheme' => ['ftp://example.com'],
            'file scheme' => ['file:///etc/passwd'],
            'javascript scheme' => ['javascript:alert(1)'],
            'gopher scheme' => ['gopher://example.com'],
            'embedded credentials' => ['https://admin:secret@example.com'],
            'localhost' => ['http://localhost'],
            'localhost with trailing dot' => ['http://localhost.'],
            'localhost subdomain' => ['https://app.localhost'],
            'dot local hostname' => ['http://myserver.local'],
            'dot internal hostname' => ['http://metadata.google.internal'],
            'docker host alias' => ['http://host.docker.internal'],
            'single label internal hostname' => ['http://redis'],
            'loopback ipv4' => ['http://127.0.0.1'],
            'zero network ipv4' => ['http://0.0.0.0'],
            'rfc1918 10/8' => ['http://10.0.0.5'],
            'rfc1918 172.16/12' => ['http://172.16.10.2'],
            'rfc1918 192.168/16' => ['http://192.168.1.1'],
            'aws metadata link-local' => ['http://169.254.169.254/latest/meta-data/'],
            'cgnat shared space' => ['http://100.64.0.1'],
            'ipv6 loopback' => ['http://[::1]'],
            'ipv6 link-local' => ['http://[fe80::1]'],
            'ipv6 unique local' => ['http://[fc00::1]'],
            'ipv4-mapped ipv6 loopback' => ['http://[::ffff:127.0.0.1]'],
            'decimal obfuscated ip' => ['http://2130706433'],
            'hex obfuscated ip' => ['http://0x7f000001'],
            'octal obfuscated ip' => ['http://0177.0.0.1'],
            'shortened loopback ip' => ['http://127.1'],
            'non-http port ssh' => ['https://example.com:22'],
            'non-http port mysql' => ['http://example.com:3306'],
            'backslash trick' => ['https://example.com\\@127.0.0.1'],
        ];
    }

    #[DataProvider('unsafeUrlProvider')]
    public function test_rejects_unsafe_or_private_urls(string $unsafeUrl): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/monitors', [
                'name' => 'Unsafe Target',
                'url' => $unsafeUrl,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url']);
    }

    public function test_dns_validation_rejects_hostnames_resolving_to_private_or_reserved_ips(): void
    {
        config(['monitoring.resolve_dns' => true]);

        $this->app->bind(DnsResolver::class, fn () => new class implements DnsResolver
        {
            public function resolveIps(string $hostname): array
            {
                return match ($hostname) {
                    'rebind-loopback.example.com' => ['127.0.0.1'],
                    'rebind-metadata.example.com' => ['93.184.216.34', '169.254.169.254'],
                    'unresolved.example.com' => [],
                    default => ['93.184.216.34'],
                };
            }
        });

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/monitors', [
                'name' => 'Rebind Loopback',
                'url' => 'https://rebind-loopback.example.com',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url']);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/monitors', [
                'name' => 'Mixed Metadata',
                'url' => 'https://rebind-metadata.example.com',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url']);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/monitors', [
                'name' => 'Unresolved Host',
                'url' => 'https://unresolved.example.com',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url']);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/monitors', [
                'name' => 'Public Host',
                'url' => 'https://public.example.com',
            ])
            ->assertCreated();
    }
}
