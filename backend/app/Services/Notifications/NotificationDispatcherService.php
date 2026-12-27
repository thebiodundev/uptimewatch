<?php

namespace App\Services\Notifications;

use App\Jobs\SendEmailNotificationJob;
use App\Jobs\SendTelegramNotificationJob;
use App\Models\HeartbeatMonitor;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

class NotificationDispatcherService
{
    public function __construct(
        private readonly NotificationMessageFormatter $formatter,
    ) {}

    public function dispatchMonitorDown(Monitor $monitor, Incident $incident, ?MonitorCheck $check = null): void
    {
        $setting = NotificationSetting::current();
        $reason = $this->formatter->formatReason($incident, $check);

        if ($setting->shouldSendEmailFor(NotificationLog::EVENT_MONITOR_DOWN)) {
            $this->createAndQueue(
                channel: NotificationLog::CHANNEL_EMAIL,
                eventType: NotificationLog::EVENT_MONITOR_DOWN,
                idempotencyKey: "incident:{$incident->id}:monitor_down:email",
                recipient: trim((string) $setting->email_recipient),
                subject: "[UptimeWatch] DOWN: {$monitor->name}",
                message: "{$monitor->name} ({$monitor->url}) is DOWN. Reason: {$reason}",
                setting: $setting,
                monitorId: $monitor->id,
                incidentId: $incident->id,
            );
        }

        if ($setting->shouldSendTelegramFor(NotificationLog::EVENT_MONITOR_DOWN)) {
            $chatId = $setting->resolvedTelegramChatId();
            if ($chatId !== null) {
                $this->createAndQueue(
                    channel: NotificationLog::CHANNEL_TELEGRAM,
                    eventType: NotificationLog::EVENT_MONITOR_DOWN,
                    idempotencyKey: "incident:{$incident->id}:monitor_down:telegram",
                    recipient: $chatId,
                    subject: null,
                    message: $this->formatter->telegramDownMessage($monitor, $incident, $check),
                    setting: $setting,
                    monitorId: $monitor->id,
                    incidentId: $incident->id,
                );
            }
        }
    }

    public function dispatchMonitorRecovered(Monitor $monitor, Incident $incident): void
    {
        $setting = NotificationSetting::current();
        $duration = $this->formatter->formatDuration($incident->durationSeconds());

        if ($setting->shouldSendEmailFor(NotificationLog::EVENT_MONITOR_RECOVERED)) {
            $this->createAndQueue(
                channel: NotificationLog::CHANNEL_EMAIL,
                eventType: NotificationLog::EVENT_MONITOR_RECOVERED,
                idempotencyKey: "incident:{$incident->id}:monitor_recovered:email",
                recipient: trim((string) $setting->email_recipient),
                subject: "[UptimeWatch] RECOVERED: {$monitor->name}",
                message: "{$monitor->name} ({$monitor->url}) is UP again after {$duration}.",
                setting: $setting,
                monitorId: $monitor->id,
                incidentId: $incident->id,
            );
        }

        if ($setting->shouldSendTelegramFor(NotificationLog::EVENT_MONITOR_RECOVERED)) {
            $chatId = $setting->resolvedTelegramChatId();
            if ($chatId !== null) {
                $this->createAndQueue(
                    channel: NotificationLog::CHANNEL_TELEGRAM,
                    eventType: NotificationLog::EVENT_MONITOR_RECOVERED,
                    idempotencyKey: "incident:{$incident->id}:monitor_recovered:telegram",
                    recipient: $chatId,
                    subject: null,
                    message: $this->formatter->telegramRecoveredMessage($monitor, $incident),
                    setting: $setting,
                    monitorId: $monitor->id,
                    incidentId: $incident->id,
                );
            }
        }
    }

    public function dispatchHeartbeatDown(HeartbeatMonitor $heartbeat, Incident $incident): void
    {
        $setting = NotificationSetting::current();
        $reason = $this->formatter->formatReason($incident);

        if ($setting->shouldSendEmailFor(NotificationLog::EVENT_MONITOR_DOWN)) {
            $this->createAndQueue(
                channel: NotificationLog::CHANNEL_EMAIL,
                eventType: NotificationLog::EVENT_MONITOR_DOWN,
                idempotencyKey: "incident:{$incident->id}:monitor_down:email",
                recipient: trim((string) $setting->email_recipient),
                subject: "[UptimeWatch] DOWN: {$heartbeat->name}",
                message: "Heartbeat monitor {$heartbeat->name} missed its expected heartbeat. {$reason}",
                setting: $setting,
                monitorId: null,
                incidentId: $incident->id,
                heartbeatMonitorId: $heartbeat->id,
            );
        }

        if ($setting->shouldSendTelegramFor(NotificationLog::EVENT_MONITOR_DOWN)) {
            $chatId = $setting->resolvedTelegramChatId();
            if ($chatId !== null) {
                $this->createAndQueue(
                    channel: NotificationLog::CHANNEL_TELEGRAM,
                    eventType: NotificationLog::EVENT_MONITOR_DOWN,
                    idempotencyKey: "incident:{$incident->id}:monitor_down:telegram",
                    recipient: $chatId,
                    subject: null,
                    message: $this->formatter->telegramHeartbeatDownMessage($heartbeat, $incident),
                    setting: $setting,
                    monitorId: null,
                    incidentId: $incident->id,
                    heartbeatMonitorId: $heartbeat->id,
                );
            }
        }
    }

    public function dispatchHeartbeatRecovered(HeartbeatMonitor $heartbeat, Incident $incident): void
    {
        $setting = NotificationSetting::current();
        $duration = $this->formatter->formatDuration($incident->durationSeconds());

        if ($setting->shouldSendEmailFor(NotificationLog::EVENT_MONITOR_RECOVERED)) {
            $this->createAndQueue(
                channel: NotificationLog::CHANNEL_EMAIL,
                eventType: NotificationLog::EVENT_MONITOR_RECOVERED,
                idempotencyKey: "incident:{$incident->id}:monitor_recovered:email",
                recipient: trim((string) $setting->email_recipient),
                subject: "[UptimeWatch] RECOVERED: {$heartbeat->name}",
                message: "Heartbeat monitor {$heartbeat->name} resumed sending heartbeats after {$duration}.",
                setting: $setting,
                monitorId: null,
                incidentId: $incident->id,
                heartbeatMonitorId: $heartbeat->id,
            );
        }

        if ($setting->shouldSendTelegramFor(NotificationLog::EVENT_MONITOR_RECOVERED)) {
            $chatId = $setting->resolvedTelegramChatId();
            if ($chatId !== null) {
                $this->createAndQueue(
                    channel: NotificationLog::CHANNEL_TELEGRAM,
                    eventType: NotificationLog::EVENT_MONITOR_RECOVERED,
                    idempotencyKey: "incident:{$incident->id}:monitor_recovered:telegram",
                    recipient: $chatId,
                    subject: null,
                    message: $this->formatter->telegramHeartbeatRecoveredMessage($heartbeat, $incident),
                    setting: $setting,
                    monitorId: null,
                    incidentId: $incident->id,
                    heartbeatMonitorId: $heartbeat->id,
                );
            }
        }
    }

    public function dispatchTestEmail(string $recipient, NotificationSetting $setting): NotificationLog
    {
        $log = NotificationLog::query()->create([
            'monitor_id' => null,
            'incident_id' => null,
            'channel' => NotificationLog::CHANNEL_EMAIL,
            'event_type' => NotificationLog::EVENT_TEST,
            'idempotency_key' => null,
            'recipient' => trim($recipient),
            'subject' => '[UptimeWatch] Test Email Notification',
            'message' => 'Test email notification triggered by administrator.',
            'status' => NotificationLog::STATUS_PENDING,
            'attempts' => 0,
        ]);

        $this->queueJob($log, $setting);

        return $log;
    }

    public function dispatchTestTelegram(string $chatId, NotificationSetting $setting): NotificationLog
    {
        $log = NotificationLog::query()->create([
            'monitor_id' => null,
            'incident_id' => null,
            'channel' => NotificationLog::CHANNEL_TELEGRAM,
            'event_type' => NotificationLog::EVENT_TEST,
            'idempotency_key' => null,
            'recipient' => trim($chatId),
            'subject' => null,
            'message' => $this->formatter->telegramTestMessage(now()),
            'status' => NotificationLog::STATUS_PENDING,
            'attempts' => 0,
        ]);

        $this->queueJob($log, $setting);

        return $log;
    }

    private function createAndQueue(
        string $channel,
        string $eventType,
        string $idempotencyKey,
        string $recipient,
        ?string $subject,
        string $message,
        NotificationSetting $setting,
        ?int $monitorId,
        ?int $incidentId,
        ?int $heartbeatMonitorId = null,
    ): ?NotificationLog {
        if (NotificationLog::query()->where('idempotency_key', $idempotencyKey)->exists()) {
            return null;
        }

        try {
            $log = NotificationLog::query()->create([
                'monitor_id' => $monitorId,
                'heartbeat_monitor_id' => $heartbeatMonitorId,
                'incident_id' => $incidentId,
                'channel' => $channel,
                'event_type' => $eventType,
                'idempotency_key' => $idempotencyKey,
                'recipient' => $recipient,
                'subject' => $subject,
                'message' => $message,
                'status' => NotificationLog::STATUS_PENDING,
                'attempts' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        try {
            $this->queueJob($log, $setting);
        } catch (\Throwable $exception) {
            $sanitizedError = SecretRedactor::sanitize($exception->getMessage())
                ?? 'Unable to enqueue notification job.';

            $log->update([
                'status' => NotificationLog::STATUS_FAILED,
                'error_message' => $sanitizedError,
            ]);

            Log::error('Failed to enqueue notification delivery job.', [
                'notification_log_id' => $log->id,
                'channel' => $channel,
                'error' => $sanitizedError,
            ]);
        }

        return $log;
    }

    private function queueJob(NotificationLog $log, NotificationSetting $setting): void
    {
        $queue = (string) config('notifications.queue', 'default');

        if ($log->channel === NotificationLog::CHANNEL_EMAIL) {
            SendEmailNotificationJob::dispatch(
                $log->id,
                $setting->max_retry_attempts,
                $setting->retry_backoff_seconds,
            )->onQueue($queue);

            return;
        }

        SendTelegramNotificationJob::dispatch(
            $log->id,
            $setting->max_retry_attempts,
            $setting->retry_backoff_seconds,
        )->onQueue($queue);
    }
}
