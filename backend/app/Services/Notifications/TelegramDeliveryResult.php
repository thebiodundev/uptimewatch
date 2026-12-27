<?php

namespace App\Services\Notifications;

final readonly class TelegramDeliveryResult
{
    public function __construct(
        public bool $succeeded,
        public bool $permanentFailure,
        public ?string $providerResponse,
        public ?string $errorMessage,
    ) {}

    public static function sent(?string $providerResponse = null): self
    {
        return new self(
            succeeded: true,
            permanentFailure: false,
            providerResponse: SecretRedactor::sanitize($providerResponse),
            errorMessage: null,
        );
    }

    public static function transientFailure(string $errorMessage, ?string $providerResponse = null): self
    {
        return new self(
            succeeded: false,
            permanentFailure: false,
            providerResponse: SecretRedactor::sanitize($providerResponse),
            errorMessage: SecretRedactor::sanitize($errorMessage) ?? 'Telegram delivery failed.',
        );
    }

    public static function permanentFailure(string $errorMessage, ?string $providerResponse = null): self
    {
        return new self(
            succeeded: false,
            permanentFailure: true,
            providerResponse: SecretRedactor::sanitize($providerResponse),
            errorMessage: SecretRedactor::sanitize($errorMessage) ?? 'Telegram rejected the request.',
        );
    }
}
