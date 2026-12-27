<?php

namespace App\Services\Notifications;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class LaravelHttpTelegramClient implements TelegramClient
{
    public function sendHtmlMessage(string $chatId, string $htmlMessage): TelegramDeliveryResult
    {
        $botToken = config('services.telegram.bot_token');
        if (! is_string($botToken) || trim($botToken) === '') {
            return TelegramDeliveryResult::permanentFailure(
                'Telegram bot token is not configured on the server.',
            );
        }

        $apiBaseUrl = rtrim((string) config('services.telegram.api_base_url', 'https://api.telegram.org'), '/');
        $timeout = max(3, min(30, (int) config('services.telegram.timeout', 10)));
        $endpoint = "{$apiBaseUrl}/bot".trim($botToken).'/sendMessage';

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout(min(5, $timeout))
                ->acceptJson()
                ->asJson()
                ->post($endpoint, [
                    'chat_id' => trim($chatId),
                    'text' => $htmlMessage,
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true,
                ]);
        } catch (ConnectionException) {
            return TelegramDeliveryResult::transientFailure(
                'Unable to reach Telegram Bot API (connection timed out or failed).',
            );
        } catch (\Throwable $exception) {
            return TelegramDeliveryResult::transientFailure(
                SecretRedactor::sanitize($exception->getMessage()) ?? 'Unexpected Telegram HTTP error.',
            );
        }

        $status = $response->status();
        $json = $response->json();

        if (! is_array($json)) {
            $message = "Telegram API returned an invalid non-JSON response (HTTP {$status}).";

            return $status >= 400 && $status < 500 && $status !== 429
                ? TelegramDeliveryResult::permanentFailure($message)
                : TelegramDeliveryResult::transientFailure($message);
        }

        $isOk = ($json['ok'] ?? false) === true;
        $messageId = is_array($json['result'] ?? null) ? ($json['result']['message_id'] ?? null) : null;

        if ($response->successful() && $isOk && $messageId !== null) {
            return TelegramDeliveryResult::sent("Telegram message_id={$messageId}");
        }

        $description = is_string($json['description'] ?? null)
            ? $json['description']
            : "Telegram API rejected request (HTTP {$status}).";

        $sanitizedDescription = SecretRedactor::sanitize($description) ?? "Telegram API error (HTTP {$status}).";
        $sanitizedBody = SecretRedactor::sanitize("http={$status} error_code=".($json['error_code'] ?? $status)." description={$sanitizedDescription}");

        if (in_array($status, [400, 401, 403, 404], true)) {
            return TelegramDeliveryResult::permanentFailure($sanitizedDescription, $sanitizedBody);
        }

        return TelegramDeliveryResult::transientFailure($sanitizedDescription, $sanitizedBody);
    }
}
