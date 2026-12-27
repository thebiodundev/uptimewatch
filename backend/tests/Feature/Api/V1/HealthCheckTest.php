<?php

namespace Tests\Feature\Api\V1;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_endpoint_returns_expected_json_payload(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'status' => 'ok',
                'application' => 'UptimeWatch',
                'version' => '1.0.0',
            ]);
    }

    public function test_health_endpoint_does_not_expose_sensitive_keys(): void
    {
        $response = $this->getJson('/api/v1/health');
        $payload = $response->json();

        $this->assertIsArray($payload);
        $this->assertSame(['status', 'application', 'version'], array_keys($payload));
    }

    public function test_unknown_api_route_returns_json_not_found_response(): void
    {
        $response = $this->get('/api/v1/non-existent-endpoint');

        $response
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'message' => 'Resource not found.',
            ]);
    }

    public function test_unsupported_method_on_health_endpoint_returns_json_error(): void
    {
        $response = $this->post('/api/v1/health');

        $response
            ->assertStatus(405)
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'message' => 'Method not allowed.',
            ]);
    }
}
