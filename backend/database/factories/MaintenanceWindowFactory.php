<?php

namespace Database\Factories;

use App\Models\MaintenanceWindow;
use App\Models\StatusPage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceWindow>
 */
class MaintenanceWindowFactory extends Factory
{
    protected $model = MaintenanceWindow::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addHours(2);

        return [
            'status_page_id' => StatusPage::factory(),
            'title' => 'Scheduled Database Maintenance',
            'description' => 'Routine infrastructure upgrade with brief intermittent latency.',
            'scheduled_start_at' => $start,
            'scheduled_end_at' => $start->copy()->addHours(2),
            'timezone' => 'UTC',
            'status' => MaintenanceWindow::STATUS_SCHEDULED,
            'is_public' => true,
        ];
    }
}
