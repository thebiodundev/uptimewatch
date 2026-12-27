<?php

namespace Database\Factories;

use App\Models\Monitor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Monitor>
 */
class MonitorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $slug = fake()->unique()->slug(2);

        return [
            'name' => fake()->company().' Website',
            'url' => "https://{$slug}.example.com",
            'description' => fake()->optional()->sentence(),
            'check_interval' => Monitor::DEFAULT_CHECK_INTERVAL,
            'timeout' => Monitor::DEFAULT_TIMEOUT,
            'expected_status_codes' => Monitor::DEFAULT_EXPECTED_STATUS_CODES,
            'is_active' => true,
        ];
    }

    public function paused(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
