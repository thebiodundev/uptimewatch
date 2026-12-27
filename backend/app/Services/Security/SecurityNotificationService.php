<?php

namespace App\Services\Security;

use App\Jobs\SendEmailNotificationJob;
use App\Jobs\SendTelegramNotificationJob;
use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use App\Services\Notifications\SecretRedactor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Throwable;

class SecurityNotificationService
{
    public const TYPE_NEW_DEVICE = 'new_device_login';

    public const TYPE_FAILED_LOGINS = 'suspicious_failed_logins';

    public const TYPE_MFA_ENABLED = 'mfa_enabled';

    public const TYPE_MFA_DISABLED = 'mfa_disabled';

    public const TYPE_PASSWORD_CHANGED = 'password_changed';

    /**
     * Safely enqueue security alert notifications using the existing Email & Telegram queue infrastructure.
     * Failures are logged and swallowed so notifications NEVER block login or security operations.
     */
    public function notify(
        string $securityEventType,
        string $title,
        string $summary,
        string $dedupeBucketKey,
    ): void {
        try {
            $setting = NotificationSetting::current();

            if (! $this->isEnabledFor($setting, $securityEventType)) {
                return;
            }

            $cleanTitle = SecretRedactor::sanitize($title, 160) ?? 'Security Alert';
            $cleanSummary = SecretRedactor::sanitize($summary, 480) ?? 'A security-sensitive account event occurred.';
            $subject = "[UptimeWatch Security] {$cleanTitle}";

            if ($setting->hasActiveEmailChannel()) {
                $this->enqueueChannel(
                    channel: NotificationLog::CHANNEL_EMAIL,
                    idempotencyKey: "security:{$securityEventType}:{$dedupeBucketKey}:email",
                    recipient: trim((string) $setting->email_recipient),
                    subject: $subject,
                    message: $cleanSummary,
                    setting: $setting,
                );
            }

            if ($setting->hasActiveTelegramChannel()) {
                $chatId = $setting->resolvedTelegramChatId();
                if ($chatId !== null) {
                    $escapedTitle = htmlspecialchars($cleanTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $escapedSummary = htmlspecialchars($cleanSummary, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $time = now()->utc()->format('Y-m-d H:i:s').' UTC';
                    $telegramBody = implode("\n", [
                        '🛡️ <b>UPTIMEWATCH SECURITY ALERT</b>',
                        '',
                        "<b>Event:</b> {$escapedTitle}",
                        '',
                        $escapedSummary,
                        '',
                        "<b>Time:</b> {$time}",
                    ]);

                    $this->enqueueChannel(
                        channel: NotificationLog::CHANNEL_TELEGRAM,
                        idempotencyKey: "security:{$securityEventType}:{$dedupeBucketKey}:telegram",
                        recipient: $chatId,
                        subject: null,
                        message: $telegramBody,
                        setting: $setting,
                    );
                }
            }
        } catch (Throwable $exception) {
            Log::warning('Failed to enqueue account security notification.', [
                'event' => $securityEventType,
                'error' => SecretRedactor::sanitize($exception->getMessage()),
            ]);
        }
    }

    private function isEnabledFor(NotificationSetting $setting, string $securityEventType): bool
    {
        return match ($securityEventType) {
            self::TYPE_NEW_DEVICE => (bool) $setting->security_notify_new_device,
            self::TYPE_FAILED_LOGINS => (bool) $setting->security_notify_failed_logins,
            self::TYPE_MFA_ENABLED, self::TYPE_MFA_DISABLED => (bool) $setting->security_notify_mfa_changes,
            self::TYPE_PASSWORD_CHANGED => (bool) $setting->security_notify_password_changed,
            default => false,
        };
    }

    private function enqueueChannel(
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
                'event_type' => NotificationLog::EVENT_SECURITY_ALERT,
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
