<?php

namespace App\Jobs;

use App\Mail\AdvancedMonitoringAlertMail;
use App\Mail\MonitorDownMail;
use App\Mail\MonitorRecoveredMail;
use App\Mail\SecurityAlertMail;
use App\Mail\TestNotificationMail;
use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use App\Services\Notifications\NotificationMessageFormatter;
use App\Services\Notifications\SecretRedactor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class SendEmailNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 30;

    public function __construct(
        public readonly int $notificationLogId,
        public readonly int $maxAttempts = NotificationSetting::DEFAULT_MAX_RETRIES,
        public readonly int $backoffSeconds = NotificationSetting::DEFAULT_BACKOFF_SECONDS,
    ) {}

    public function tries(): int
    {
        return max(NotificationSetting::MIN_RETRIES, min(NotificationSetting::MAX_RETRIES, $this->maxAttempts));
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        $base = max(NotificationSetting::MIN_BACKOFF_SECONDS, min(NotificationSetting::MAX_BACKOFF_SECONDS, $this->backoffSeconds));

        return [$base, $base * 2, $base * 4];
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("notification-email-{$this->notificationLogId}"))
                ->dontRelease()
                ->expireAfter(60),
        ];
    }

    public function handle(NotificationMessageFormatter $formatter): void
    {
        $log = DB::transaction(function (): ?NotificationLog {
            $locked = NotificationLog::query()
                ->with(['monitor', 'heartbeatMonitor', 'incident'])
                ->whereKey($this->notificationLogId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->status === NotificationLog::STATUS_SENT) {
                return null;
            }

            $locked->update([
                'attempts' => $locked->attempts + 1,
            ]);

            return $locked->fresh(['monitor', 'heartbeatMonitor', 'incident']);
        });

        if ($log === null) {
            return;
        }

        if (filter_var($log->recipient, FILTER_VALIDATE_EMAIL) === false) {
            $log->update([
                'status' => NotificationLog::STATUS_FAILED,
                'error_message' => 'Invalid email recipient address.',
            ]);
            $this->fail(new RuntimeException('Invalid email recipient address.'));

            return;
        }

        try {
            $mailable = $this->buildMailable($log, $formatter);
            Mail::to($log->recipient)->send($mailable);

            $log->update([
                'status' => NotificationLog::STATUS_SENT,
                'provider_response' => SecretRedactor::sanitize('Delivered via '.config('mail.default', 'smtp').' mailer.'),
                'error_message' => null,
                'sent_at' => now(),
            ]);
        } catch (Throwable $exception) {
            $sanitizedError = SecretRedactor::sanitize($exception->getMessage())
                ?? 'SMTP delivery failed.';

            $log->update([
                'error_message' => $sanitizedError,
            ]);

            Log::warning('Email notification delivery attempt failed.', [
                'notification_log_id' => $log->id,
                'attempt' => $log->attempts,
                'error' => $sanitizedError,
            ]);

            throw new RuntimeException($sanitizedError, 0);
        }
    }

    public function failed(Throwable $exception): void
    {
        $sanitizedError = SecretRedactor::sanitize($exception->getMessage())
            ?? 'Email delivery failed after maximum retry attempts.';

        NotificationLog::query()
            ->whereKey($this->notificationLogId)
            ->where('status', '!=', NotificationLog::STATUS_SENT)
            ->update([
                'status' => NotificationLog::STATUS_FAILED,
                'error_message' => $sanitizedError,
            ]);
    }

    private function buildMailable(NotificationLog $log, NotificationMessageFormatter $formatter): AdvancedMonitoringAlertMail|MonitorDownMail|MonitorRecoveredMail|SecurityAlertMail|TestNotificationMail
    {
        if ($log->event_type === NotificationLog::EVENT_ADVANCED_ALERT) {
            $base = rtrim((string) config('notifications.frontend_url', 'http://localhost:5173'), '/');
            $subject = $log->subject ?: '[UptimeWatch Alert] Advanced Monitoring Notification';
            $isRecovery = str_contains($subject, '[UptimeWatch Recovered]');
            $title = trim(str_replace(['[UptimeWatch Alert]', '[UptimeWatch Recovered]'], '', $subject)) ?: 'Advanced Monitoring Alert';

            return new AdvancedMonitoringAlertMail(
                alertSubject: $subject,
                alertTitle: $title,
                alertSummary: $log->message,
                isRecovery: $isRecovery,
                occurredAt: $formatter->formatTimestamp($log->created_at ?? now()),
                dashboardUrl: "{$base}/advanced-monitoring",
            );
        }

        if ($log->event_type === NotificationLog::EVENT_SECURITY_ALERT) {
            $base = rtrim((string) config('notifications.frontend_url', 'http://localhost:5173'), '/');
            $subject = $log->subject ?: '[UptimeWatch Security] Account Security Alert';
            $title = trim(str_replace('[UptimeWatch Security]', '', $subject)) ?: 'Account Security Alert';

            return new SecurityAlertMail(
                alertSubject: $subject,
                alertTitle: $title,
                alertSummary: $log->message,
                occurredAt: $formatter->formatTimestamp($log->created_at ?? now()),
                dashboardUrl: "{$base}/settings",
            );
        }

        if ($log->event_type === NotificationLog::EVENT_TEST) {
            return new TestNotificationMail(
                sentAt: $formatter->formatTimestamp(now()),
                dashboardUrl: $formatter->dashboardHomeUrl(),
            );
        }

        $monitor = $log->monitor;
        $heartbeat = $log->heartbeatMonitor;
        $incident = $log->incident;

        if (($monitor === null && $heartbeat === null) || $incident === null) {
            return new TestNotificationMail(
                sentAt: $formatter->formatTimestamp(now()),
                dashboardUrl: $formatter->dashboardHomeUrl(),
            );
        }

        $targetName = $monitor?->name ?? $heartbeat->name;
        $targetUrl = $monitor?->url
            ?? "External Heartbeat (every {$heartbeat->expected_interval_minutes}m + {$heartbeat->grace_period_minutes}m grace)";

        if ($log->event_type === NotificationLog::EVENT_MONITOR_RECOVERED) {
            return new MonitorRecoveredMail(
                monitorName: $targetName,
                monitorUrl: $targetUrl,
                incidentId: $incident->id,
                outageDuration: $formatter->formatDuration($incident->durationSeconds()),
                recoveredAt: $formatter->formatTimestamp($incident->resolved_at ?? now()),
                dashboardUrl: $formatter->dashboardIncidentUrl($incident),
            );
        }

        return new MonitorDownMail(
            monitorName: $targetName,
            monitorUrl: $targetUrl,
            incidentId: $incident->id,
            reason: $formatter->formatReason($incident),
            startedAt: $formatter->formatTimestamp($incident->started_at),
            detectedAt: $formatter->formatTimestamp($log->created_at ?? now()),
            dashboardUrl: $formatter->dashboardIncidentUrl($incident),
        );
    }
}
