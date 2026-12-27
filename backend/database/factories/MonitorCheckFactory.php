<?php

namespace Database\Factories;

use App\Models\Monitor;
use App\Models\MonitorCheck;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitorCheck>
 */
class MonitorCheckFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'monitor_id' => Monitor::factory(),
            'status' => MonitorCheck::STATUS_UP,
            'http_status_code' => 200,
            'response_time_ms' => fake()->numberBetween(45, 350),
            'error_message' => null,
            'checked_at' => now(),
        ];
    }

    public function down(?int $httpStatus = null, string $error = 'Connection timed out'): static
    {
        return $this->state(fn (): array => [
            'status' => MonitorCheck::STATUS_DOWN,
            'http_status_code' => $httpStatus,
            'response_time_ms' => $httpStatus !== null ? fake()->numberBetween(80, 600) : null,
            'error_message' => $error,
        ]);
    }
}
