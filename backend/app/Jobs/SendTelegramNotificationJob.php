<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use App\Services\Notifications\SecretRedactor;
use App\Services\Notifications\TelegramClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendTelegramNotificationJob implements ShouldQueue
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
            (new WithoutOverlapping("notification-telegram-{$this->notificationLogId}"))
                ->dontRelease()
                ->expireAfter(60),
        ];
    }

    public function handle(TelegramClient $telegramClient): void
    {
        $log = DB::transaction(function (): ?NotificationLog {
            $locked = NotificationLog::query()
                ->whereKey($this->notificationLogId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->status === NotificationLog::STATUS_SENT) {
                return null;
            }

            $locked->update([
                'attempts' => $locked->attempts + 1,
            ]);

            return $locked->fresh();
        });

        if ($log === null) {
            return;
        }

        $result = $telegramClient->sendHtmlMessage($log->recipient, $log->message);

        if ($result->succeeded) {
            $log->update([
                'status' => NotificationLog::STATUS_SENT,
                'provider_response' => $result->providerResponse,
                'error_message' => null,
                'sent_at' => now(),
            ]);

            return;
        }

        if ($result->permanentFailure) {
            $log->update([
                'status' => NotificationLog::STATUS_FAILED,
                'provider_response' => $result->providerResponse,
                'error_message' => $result->errorMessage,
            ]);

            Log::warning('Telegram notification failed permanently.', [
                'notification_log_id' => $log->id,
                'error' => $result->errorMessage,
            ]);

            $this->fail(new RuntimeException($result->errorMessage ?? 'Telegram rejected the request.'));

            return;
        }

        $log->update([
            'provider_response' => $result->providerResponse,
            'error_message' => $result->errorMessage,
        ]);

        Log::warning('Telegram notification transient delivery failure.', [
            'notification_log_id' => $log->id,
            'attempt' => $log->attempts,
            'error' => $result->errorMessage,
        ]);

        throw new RuntimeException($result->errorMessage ?? 'Transient Telegram delivery failure.');
    }

    public function failed(Throwable $exception): void
    {
        $sanitizedError = SecretRedactor::sanitize($exception->getMessage())
            ?? 'Telegram delivery failed after maximum retry attempts.';

        NotificationLog::query()
            ->whereKey($this->notificationLogId)
            ->where('status', '!=', NotificationLog::STATUS_SENT)
            ->update([
                'status' => NotificationLog::STATUS_FAILED,
                'error_message' => $sanitizedError,
            ]);
    }
}
