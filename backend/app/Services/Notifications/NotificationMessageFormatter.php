<?php

namespace App\Services\Notifications;

use App\Models\HeartbeatMonitor;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use Carbon\CarbonInterface;

class NotificationMessageFormatter
{
    public function formatDuration(int $seconds): string
    {
        $total = max(0, $seconds);
        if ($total < 60) {
            return "{$total}s";
        }

        $days = intdiv($total, 86400);
        $hours = intdiv($total % 86400, 3600);
        $minutes = intdiv($total % 3600, 60);
        $secs = $total % 60;

        if ($days > 0) {
            return $hours > 0 ? "{$days}d {$hours}h" : "{$days}d";
        }
        if ($hours > 0) {
            return $minutes > 0 ? "{$hours}h {$minutes}m" : "{$hours}h";
        }

        return $secs > 0 ? "{$minutes}m {$secs}s" : "{$minutes}m";
    }

    public function formatReason(Incident $incident, ?MonitorCheck $check = null): string
    {
        if ($check !== null && $check->error_message) {
            return SecretRedactor::sanitize($check->error_message) ?? 'Check failed.';
        }

        if ($check !== null && $check->http_status_code !== null) {
            return "Unexpected HTTP status {$check->http_status_code}";
        }

        return SecretRedactor::sanitize($incident->description) ?? 'Consecutive monitoring checks failed.';
    }

    public function dashboardIncidentUrl(Incident $incident): string
    {
        $base = rtrim((string) config('notifications.frontend_url', 'http://localhost:5173'), '/');

        return "{$base}/incidents/{$incident->id}";
    }

    public function dashboardHomeUrl(): string
    {
        $base = rtrim((string) config('notifications.frontend_url', 'http://localhost:5173'), '/');

        return "{$base}/dashboard";
    }

    public function telegramDownMessage(Monitor $monitor, Incident $incident, ?MonitorCheck $check = null): string
    {
        $name = $this->escapeHtml($monitor->name);
        $url = $this->escapeHtml($monitor->url);
        $reason = $this->escapeHtml($this->formatReason($incident, $check));
        $time = $this->escapeHtml($this->formatTimestamp($incident->started_at));

        return implode("\n", [
            '🚨 <b>UPTIMEWATCH ALERT</b>',
            '',
            "<b>Website:</b> {$name}",
            "<b>URL:</b> {$url}",
            '<b>Status:</b> DOWN',
            '',
            "<b>Reason:</b> {$reason}",
            '',
            'An outage has been detected.',
            '',
            "<b>Time:</b> {$time}",
        ]);
    }

    public function telegramRecoveredMessage(Monitor $monitor, Incident $incident): string
    {
        $name = $this->escapeHtml($monitor->name);
        $url = $this->escapeHtml($monitor->url);
        $duration = $this->escapeHtml($this->formatDuration($incident->durationSeconds()));
        $recovered = $this->escapeHtml($this->formatTimestamp($incident->resolved_at ?? now()));

        return implode("\n", [
            '✅ <b>UPTIMEWATCH RECOVERY</b>',
            '',
            "<b>Website:</b> {$name}",
            "<b>URL:</b> {$url}",
            '<b>Status:</b> UP',
            '',
            'Your website is responding again.',
            '',
            "<b>Outage duration:</b> {$duration}",
            "<b>Recovered:</b> {$recovered}",
        ]);
    }

    public function telegramHeartbeatDownMessage(HeartbeatMonitor $heartbeat, Incident $incident): string
    {
        $name = $this->escapeHtml($heartbeat->name);
        $reason = $this->escapeHtml($this->formatReason($incident));
        $time = $this->escapeHtml($this->formatTimestamp($incident->started_at));
        $schedule = $this->escapeHtml("Every {$heartbeat->expected_interval_minutes}m (+{$heartbeat->grace_period_minutes}m grace)");

        return implode("\n", [
            '🚨 <b>UPTIMEWATCH HEARTBEAT ALERT</b>',
            '',
            "<b>Heartbeat:</b> {$name}",
            "<b>Schedule:</b> {$schedule}",
            '<b>Status:</b> DOWN',
            '',
            "<b>Reason:</b> {$reason}",
            '',
            'An expected heartbeat was missed.',
            '',
            "<b>Time:</b> {$time}",
        ]);
    }

    public function telegramHeartbeatRecoveredMessage(HeartbeatMonitor $heartbeat, Incident $incident): string
    {
        $name = $this->escapeHtml($heartbeat->name);
        $duration = $this->escapeHtml($this->formatDuration($incident->durationSeconds()));
        $recovered = $this->escapeHtml($this->formatTimestamp($incident->resolved_at ?? now()));

        return implode("\n", [
            '✅ <b>UPTIMEWATCH HEARTBEAT RECOVERY</b>',
            '',
            "<b>Heartbeat:</b> {$name}",
            '<b>Status:</b> UP',
            '',
            'Your scheduled job or service is sending heartbeats again.',
            '',
            "<b>Outage duration:</b> {$duration}",
            "<b>Recovered:</b> {$recovered}",
        ]);
    }

    public function telegramTestMessage(CarbonInterface $sentAt): string
    {
        $time = $this->escapeHtml($this->formatTimestamp($sentAt));

        return implode("\n", [
            '🔔 <b>UPTIMEWATCH TEST</b>',
            '',
            'Your Telegram notification channel is connected and working.',
            '',
            "<b>Sent:</b> {$time}",
        ]);
    }

    public function formatTimestamp(CarbonInterface $timestamp): string
    {
        return $timestamp->copy()->utc()->format('Y-m-d H:i:s').' UTC';
    }

    private function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
