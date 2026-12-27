<?php

namespace Database\Factories;

use App\Models\Incident;
use App\Models\Monitor;
use App\Models\NotificationLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationLog>
 */
class NotificationLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'monitor_id' => Monitor::factory(),
            'incident_id' => Incident::factory(),
            'channel' => NotificationLog::CHANNEL_EMAIL,
            'event_type' => NotificationLog::EVENT_MONITOR_DOWN,
            'idempotency_key' => null,
            'recipient' => 'admin@example.com',
            'subject' => '[UptimeWatch] DOWN: Example Website',
            'message' => 'Website outage detected.',
            'status' => NotificationLog::STATUS_SENT,
            'provider_response' => 'Accepted by mail transport.',
            'error_message' => null,
            'attempts' => 1,
            'sent_at' => now(),
        ];
    }

    public function failed(string $error = 'SMTP connection failed.'): static
    {
        return $this->state(fn (): array => [
            'status' => NotificationLog::STATUS_FAILED,
            'provider_response' => null,
            'error_message' => $error,
            'attempts' => 3,
            'sent_at' => null,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (): array => [
            'status' => NotificationLog::STATUS_PENDING,
            'provider_response' => null,
            'error_message' => null,
            'attempts' => 0,
            'sent_at' => null,
        ]);
    }
}
