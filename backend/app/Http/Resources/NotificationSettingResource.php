<?php

namespace App\Http\Resources;

use App\Models\NotificationSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin NotificationSetting
 */
class NotificationSettingResource extends JsonResource
{
    /**
     * Returns notification preferences and safe server configuration status.
     * NEVER includes SMTP passwords, Telegram bot tokens, or secrets.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $mailer = (string) config('mail.default', 'log');
        $smtpHost = config('mail.mailers.smtp.host');
        $smtpConfigured = $mailer === 'smtp'
            && is_string($smtpHost)
            && trim($smtpHost) !== '';

        $botToken = config('services.telegram.bot_token');
        $telegramBotConfigured = is_string($botToken) && trim($botToken) !== '';

        $envChatId = config('services.telegram.chat_id');

        return [
            'email_enabled' => $this->email_enabled,
            'email_recipient' => $this->email_recipient,
            'email_notify_down' => $this->email_notify_down,
            'email_notify_recovered' => $this->email_notify_recovered,
            'telegram_enabled' => $this->telegram_enabled,
            'telegram_chat_id' => $this->telegram_chat_id,
            'telegram_notify_down' => $this->telegram_notify_down,
            'telegram_notify_recovered' => $this->telegram_notify_recovered,
            'notify_on_down' => $this->notify_on_down,
            'notify_on_recovery' => $this->notify_on_recovery,
            'max_retry_attempts' => $this->max_retry_attempts,
            'retry_backoff_seconds' => $this->retry_backoff_seconds,
            'updated_at' => $this->updated_at?->toISOString(),
            'server_config' => [
                'mail_mailer' => $mailer,
                'mail_from_address' => (string) config('mail.from.address', ''),
                'mail_from_name' => (string) config('mail.from.name', 'UptimeWatch'),
                'smtp_configured' => $smtpConfigured,
                'telegram_bot_configured' => $telegramBotConfigured,
                'telegram_default_chat_id' => is_string($envChatId) && trim($envChatId) !== ''
                    ? trim($envChatId)
                    : null,
            ],
        ];
    }
}
