<?php

namespace Database\Factories;

use App\Models\Incident;
use App\Models\Monitor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Incident>
 */
class IncidentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'monitor_id' => Monitor::factory(),
            'title' => 'Website is down',
            'description' => 'Consecutive monitoring checks failed.',
            'status' => Incident::STATUS_OPEN,
            'started_at' => now()->subMinutes(10),
            'resolved_at' => null,
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn (): array => [
            'status' => Incident::STATUS_RESOLVED,
            'started_at' => now()->subMinutes(30),
            'resolved_at' => now()->subMinutes(15),
        ]);
    }
}
