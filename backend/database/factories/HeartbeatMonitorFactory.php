<?php

namespace Database\Factories;

use App\Models\HeartbeatMonitor;
use App\Services\Heartbeats\HeartbeatTokenService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HeartbeatMonitor>
 */
class HeartbeatMonitorFactory extends Factory
{
    protected $model = HeartbeatMonitor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $tokenService = new HeartbeatTokenService;
        $generated = $tokenService->generateToken();

        return [
            'public_id' => $tokenService->generatePublicId(),
            'name' => fake()->words(3, true).' Job',
            'description' => fake()->sentence(),
            'token_hash' => $generated['hash'],
            'token_prefix' => $generated['prefix'],
            'expected_interval_minutes' => 60,
            'grace_period_minutes' => 5,
            'is_active' => true,
            'current_status' => HeartbeatMonitor::STATUS_PENDING,
            'last_heartbeat_at' => null,
            'next_expected_at' => null,
            'last_incident_at' => null,
        ];
    }

    public function healthy(): static
    {
        return $this->state(fn (): array => [
            'is_active' => true,
            'current_status' => HeartbeatMonitor::STATUS_UP,
            'last_heartbeat_at' => now()->utc()->subMinutes(5),
            'next_expected_at' => now()->utc()->addMinutes(55),
        ]);
    }

    public function down(): static
    {
        return $this->state(fn (): array => [
            'is_active' => true,
            'current_status' => HeartbeatMonitor::STATUS_DOWN,
            'last_heartbeat_at' => now()->utc()->subHours(2),
            'next_expected_at' => now()->utc()->subHour(),
            'last_incident_at' => now()->utc()->subMinutes(50),
        ]);
    }

    public function paused(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
            'next_expected_at' => null,
        ]);
    }
}
