<?php

namespace App\Services\AdvancedMonitoring;

final readonly class ContentFetchResult
{
    public function __construct(
        public bool $succeeded,
        public ?int $httpStatusCode = null,
        public ?int $responseTimeMs = null,
        public ?string $contentType = null,
        public ?int $bytesRead = null,
        public ?string $body = null,
        public ?string $errorMessage = null,
    ) {}

    public static function failed(string $errorMessage, ?int $httpStatusCode = null, ?int $responseTimeMs = null): self
    {
        return new self(
            succeeded: false,
            httpStatusCode: $httpStatusCode,
            responseTimeMs: $responseTimeMs,
            errorMessage: $errorMessage,
        );
    }
}
