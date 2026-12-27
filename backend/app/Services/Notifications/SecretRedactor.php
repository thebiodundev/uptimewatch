<?php

namespace App\Services\Notifications;

use Illuminate\Support\Str;

class SecretRedactor
{
    public static function sanitize(?string $text, int $maxLength = 490): ?string
    {
        if ($text === null) {
            return null;
        }

        $sanitized = $text;

        $knownSecrets = array_filter([
            config('services.telegram.bot_token'),
            config('mail.mailers.smtp.password'),
            config('app.key'),
        ], static fn (mixed $value): bool => is_string($value) && strlen(trim($value)) >= 4);

        foreach ($knownSecrets as $secret) {
            $sanitized = str_replace(trim($secret), '[REDACTED]', $sanitized);
        }

        // Redact Telegram bot token URL segments (bot123456789:AA...)
        $sanitized = (string) preg_replace('/bot\d{5,}:[A-Za-z0-9_-]{10,}/', 'bot[REDACTED]', $sanitized);

        // Redact UptimeWatch heartbeat tokens (uwhb_... and /heartbeat/<token>)
        $sanitized = (string) preg_replace('/uwhb_[a-f0-9]{16,}/i', 'uwhb_[REDACTED]', $sanitized);
        $sanitized = (string) preg_replace('#(/heartbeat/)[A-Za-z0-9_-]{12,}#i', '$1[REDACTED]', $sanitized);

        // Redact TOTP otpauth URIs and MFA secret query params
        $sanitized = (string) preg_replace('#otpauth://[^\s"\']+#i', 'otpauth://[REDACTED]', $sanitized);

        // Redact credential-style URLs or key=value secrets
        $sanitized = (string) preg_replace('/(password|pass|token|secret)\s*[:=]\s*[^\s;,&]+/i', '$1=[REDACTED]', $sanitized);
        $sanitized = (string) preg_replace('#(https?|smtps?)://[^/\s:@]+:[^/\s@]+@#i', '$1://[REDACTED]@', $sanitized);

        $sanitized = trim((string) preg_replace('/\s+/', ' ', $sanitized));

        if ($sanitized === '') {
            return null;
        }

        return Str::limit($sanitized, $maxLength, '…');
    }
}
