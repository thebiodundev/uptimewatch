<?php

namespace App\Services\Monitoring;

final readonly class HttpProbeResult
{
    public function __construct(
        public bool $succeeded,
        public ?int $httpStatusCode,
        public ?int $responseTimeMs,
        public ?string $errorMessage,
    ) {}

    public static function response(int $httpStatusCode, int $responseTimeMs): self
    {
        return new self(
            succeeded: true,
            httpStatusCode: $httpStatusCode,
            responseTimeMs: max(0, $responseTimeMs),
            errorMessage: null,
        );
    }

    public static function failed(string $errorMessage, ?int $responseTimeMs = null): self
    {
        return new self(
            succeeded: false,
            httpStatusCode: null,
            responseTimeMs: $responseTimeMs !== null ? max(0, $responseTimeMs) : null,
            errorMessage: $errorMessage,
        );
    }
}
