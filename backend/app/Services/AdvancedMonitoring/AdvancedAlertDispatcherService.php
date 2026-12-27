<?php

namespace App\Services\AdvancedMonitoring;

use App\Jobs\SendEmailNotificationJob;
use App\Jobs\SendTelegramNotificationJob;
use App\Models\AdvancedMonitoringIncident;
use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use App\Services\Notifications\SecretRedactor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdvancedAlertDispatcherService
{
    public const POLICY_SSL_EXPIRY = 'ssl_expiry';

    public const POLICY_SSL_ERROR = 'ssl_errors';

    public const POLICY_DOMAIN_EXPIRY = 'domain_expiry';

    public const POLICY_DNS_CHANGE = 'dns_changes';

    public const POLICY_SLOW_RESPONSE = 'slow_response';

    public const POLICY_CONTENT_FAILURE = 'content_failures';

    public function openOrUpdateIncident(
        string $category,
        string $subjectType,
        int $subjectId,
        string $subjectName,
        string $severity,
        string $title,
        string $description,
        bool $suppressedByMaintenance = false,
    ): AdvancedMonitoringIncident {
        $existing = AdvancedMonitoringIncident::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->where('category', $category)
            ->where('status', AdvancedMonitoringIncident::STATUS_OPEN)
            ->first();

        if ($existing !== null) {
            $existing->update([
                'severity' => $severity,
                'title' => $title,
                'description' => $description,
                'suppressed_by_maintenance' => $suppressedByMaintenance,
            ]);

            return $existing->fresh();
        }

        return AdvancedMonitoringIncident::query()->create([
            'category' => $category,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'subject_name' => $subjectName,
            'severity' => $severity,
            'title' => $title,
            'description' => $description,
            'status' => AdvancedMonitoringIncident::STATUS_OPEN,
            'suppressed_by_maintenance' => $suppressedByMaintenance,
            'started_at' => now()->utc(),
            'resolved_at' => null,
        ]);
    }

    public function resolveOpenIncident(
        string $category,
        string $subjectType,
        int $subjectId,
    ): ?AdvancedMonitoringIncident {
        $existing = AdvancedMonitoringIncident::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->where('category', $category)
            ->where('status', AdvancedMonitoringIncident::STATUS_OPEN)
            ->first();

        if ($existing === null) {
            return null;
        }

        $existing->update([
            'status' => AdvancedMonitoringIncident::STATUS_RESOLVED,
            'resolved_at' => now()->utc(),
        ]);

        return $existing->fresh();
    }

    public function dispatchAlert(
        string $policy,
        string $title,
        string $summary,
        string $dedupeKey,
        bool $isRecovery = false,
        bool $suppressedByMaintenance = false,
    ): void {
        if ($suppressedByMaintenance) {
            return;
        }

        try {
            $setting = NotificationSetting::current();
            if (! $this->isPolicyEnabled($setting, $policy)) {
                return;
            }

            $cleanTitle = SecretRedactor::sanitize($title, 160) ?? 'Advanced Monitoring Alert';
            $cleanSummary = SecretRedactor::sanitize($summary, 480) ?? 'An advanced monitoring threshold was triggered.';
            $prefix = $isRecovery ? '[UptimeWatch Recovered]' : '[UptimeWatch Alert]';
            $subject = "{$prefix} {$cleanTitle}";

            if ($setting->hasActiveEmailChannel()) {
                $this->enqueue(
                    channel: NotificationLog::CHANNEL_EMAIL,
                    idempotencyKey: "adv:{$policy}:{$dedupeKey}:email",
                    recipient: trim((string) $setting->email_recipient),
                    subject: $subject,
                    message: $cleanSummary,
                    setting: $setting,
                );
            }

            if ($setting->hasActiveTelegramChannel()) {
                $chatId = $setting->resolvedTelegramChatId();
                if ($chatId !== null) {
                    $emoji = $isRecovery ? '✅' : '⚠️';
                    $heading = $isRecovery ? 'UPTIMEWATCH RECOVERY' : 'UPTIMEWATCH ADVANCED ALERT';
                    $escapedTitle = htmlspecialchars($cleanTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $escapedSummary = htmlspecialchars($cleanSummary, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $time = now()->utc()->format('Y-m-d H:i:s').' UTC';

                    $body = implode("\n", [
                        "{$emoji} <b>{$heading}</b>",
                        '',
                        "<b>Alert:</b> {$escapedTitle}",
                        '',
                        $escapedSummary,
                        '',
                        "<b>Time:</b> {$time}",
                    ]);

                    $this->enqueue(
                        channel: NotificationLog::CHANNEL_TELEGRAM,
                        idempotencyKey: "adv:{$policy}:{$dedupeKey}:telegram",
                        recipient: $chatId,
                        subject: null,
                        message: $body,
                        setting: $setting,
                    );
                }
            }
        } catch (Throwable $exception) {
            Log::warning('Failed to enqueue advanced monitoring alert.', [
                'policy' => $policy,
                'error' => SecretRedactor::sanitize($exception->getMessage()),
            ]);
        }
    }

    private function isPolicyEnabled(NotificationSetting $setting, string $policy): bool
    {
        return match ($policy) {
            self::POLICY_SSL_EXPIRY => (bool) $setting->adv_notify_ssl_expiry,
            self::POLICY_SSL_ERROR => (bool) $setting->adv_notify_ssl_errors,
            self::POLICY_DOMAIN_EXPIRY => (bool) $setting->adv_notify_domain_expiry,
            self::POLICY_DNS_CHANGE => (bool) $setting->adv_notify_dns_changes,
            self::POLICY_SLOW_RESPONSE => (bool) $setting->adv_notify_slow_response,
            self::POLICY_CONTENT_FAILURE => (bool) $setting->adv_notify_content_failures,
            default => false,
        };
    }

    private function enqueue(
        string $channel,
        string $idempotencyKey,
        string $recipient,
        ?string $subject,
        string $message,
        NotificationSetting $setting,
    ): void {
        if (NotificationLog::query()->where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        try {
            $log = NotificationLog::query()->create([
                'monitor_id' => null,
                'heartbeat_monitor_id' => null,
                'incident_id' => null,
                'channel' => $channel,
                'event_type' => NotificationLog::EVENT_ADVANCED_ALERT,
                'idempotency_key' => $idempotencyKey,
                'recipient' => $recipient,
                'subject' => $subject,
                'message' => $message,
                'status' => NotificationLog::STATUS_PENDING,
                'attempts' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            return;
        }

        $queue = (string) config('notifications.queue', 'default');

        if ($channel === NotificationLog::CHANNEL_EMAIL) {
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
