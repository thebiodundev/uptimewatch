<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'singleton_key',
    'email_enabled',
    'email_recipient',
    'email_notify_down',
    'email_notify_recovered',
    'telegram_enabled',
    'telegram_chat_id',
    'telegram_notify_down',
    'telegram_notify_recovered',
    'notify_on_down',
    'notify_on_recovery',
    'security_notify_new_device',
    'security_notify_failed_logins',
    'security_notify_mfa_changes',
    'security_notify_password_changed',
    'adv_notify_ssl_expiry',
    'adv_notify_ssl_errors',
    'adv_notify_domain_expiry',
    'adv_notify_dns_changes',
    'adv_notify_slow_response',
    'adv_notify_content_failures',
    'max_retry_attempts',
    'retry_backoff_seconds',
])]
class NotificationSetting extends Model
{
    public const SINGLETON_KEY = 'global';

    public const DEFAULT_MAX_RETRIES = 3;

    public const MIN_RETRIES = 1;

    public const MAX_RETRIES = 5;

    public const DEFAULT_BACKOFF_SECONDS = 30;

    public const MIN_BACKOFF_SECONDS = 10;

    public const MAX_BACKOFF_SECONDS = 600;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'singleton_key' => self::SINGLETON_KEY,
        'email_enabled' => false,
        'email_notify_down' => true,
        'email_notify_recovered' => true,
        'telegram_enabled' => false,
        'telegram_notify_down' => true,
        'telegram_notify_recovered' => true,
        'notify_on_down' => true,
        'notify_on_recovery' => true,
        'security_notify_new_device' => true,
        'security_notify_failed_logins' => true,
        'security_notify_mfa_changes' => true,
        'security_notify_password_changed' => true,
        'adv_notify_ssl_expiry' => true,
        'adv_notify_ssl_errors' => true,
        'adv_notify_domain_expiry' => true,
        'adv_notify_dns_changes' => true,
        'adv_notify_slow_response' => true,
        'adv_notify_content_failures' => true,
        'max_retry_attempts' => self::DEFAULT_MAX_RETRIES,
        'retry_backoff_seconds' => self::DEFAULT_BACKOFF_SECONDS,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_enabled' => 'boolean',
            'email_notify_down' => 'boolean',
            'email_notify_recovered' => 'boolean',
            'telegram_enabled' => 'boolean',
            'telegram_notify_down' => 'boolean',
            'telegram_notify_recovered' => 'boolean',
            'notify_on_down' => 'boolean',
            'notify_on_recovery' => 'boolean',
            'security_notify_new_device' => 'boolean',
            'security_notify_failed_logins' => 'boolean',
            'security_notify_mfa_changes' => 'boolean',
            'security_notify_password_changed' => 'boolean',
            'adv_notify_ssl_expiry' => 'boolean',
            'adv_notify_ssl_errors' => 'boolean',
            'adv_notify_domain_expiry' => 'boolean',
            'adv_notify_dns_changes' => 'boolean',
            'adv_notify_slow_response' => 'boolean',
            'adv_notify_content_failures' => 'boolean',
            'max_retry_attempts' => 'integer',
            'retry_backoff_seconds' => 'integer',
        ];
    }

    public static function current(): self
    {
        $defaultChatId = config('services.telegram.chat_id');

        return self::query()->firstOrCreate(
            ['singleton_key' => self::SINGLETON_KEY],
            [
                'email_enabled' => false,
                'email_recipient' => null,
                'email_notify_down' => true,
                'email_notify_recovered' => true,
                'telegram_enabled' => false,
                'telegram_chat_id' => is_string($defaultChatId) && trim($defaultChatId) !== ''
                    ? trim($defaultChatId)
                    : null,
                'telegram_notify_down' => true,
                'telegram_notify_recovered' => true,
                'notify_on_down' => true,
                'notify_on_recovery' => true,
                'security_notify_new_device' => true,
                'security_notify_failed_logins' => true,
                'security_notify_mfa_changes' => true,
                'security_notify_password_changed' => true,
                'adv_notify_ssl_expiry' => true,
                'adv_notify_ssl_errors' => true,
                'adv_notify_domain_expiry' => true,
                'adv_notify_dns_changes' => true,
                'adv_notify_slow_response' => true,
                'adv_notify_content_failures' => true,
                'max_retry_attempts' => self::DEFAULT_MAX_RETRIES,
                'retry_backoff_seconds' => self::DEFAULT_BACKOFF_SECONDS,
            ],
        );
    }

    public function resolvedTelegramChatId(): ?string
    {
        $chatId = $this->telegram_chat_id;
        if (is_string($chatId) && trim($chatId) !== '') {
            return trim($chatId);
        }

        $envChatId = config('services.telegram.chat_id');
        if (is_string($envChatId) && trim($envChatId) !== '') {
            return trim($envChatId);
        }

        return null;
    }

    public function shouldSendEmailFor(string $eventType): bool
    {
        if (! $this->email_enabled || ! is_string($this->email_recipient) || trim($this->email_recipient) === '') {
            return false;
        }

        return match ($eventType) {
            NotificationLog::EVENT_MONITOR_DOWN => $this->notify_on_down && $this->email_notify_down,
            NotificationLog::EVENT_MONITOR_RECOVERED => $this->notify_on_recovery && $this->email_notify_recovered,
            default => false,
        };
    }

    public function shouldSendTelegramFor(string $eventType): bool
    {
        $botToken = config('services.telegram.bot_token');
        if (! $this->telegram_enabled || ! is_string($botToken) || trim($botToken) === '') {
            return false;
        }

        if ($this->resolvedTelegramChatId() === null) {
            return false;
        }

        return match ($eventType) {
            NotificationLog::EVENT_MONITOR_DOWN => $this->notify_on_down && $this->telegram_notify_down,
            NotificationLog::EVENT_MONITOR_RECOVERED => $this->notify_on_recovery && $this->telegram_notify_recovered,
            default => false,
        };
    }

    public function hasActiveEmailChannel(): bool
    {
        return $this->email_enabled
            && is_string($this->email_recipient)
            && trim($this->email_recipient) !== '';
    }

    public function hasActiveTelegramChannel(): bool
    {
        $botToken = config('services.telegram.bot_token');

        return $this->telegram_enabled
            && is_string($botToken)
            && trim($botToken) !== ''
            && $this->resolvedTelegramChatId() !== null;
    }
}
