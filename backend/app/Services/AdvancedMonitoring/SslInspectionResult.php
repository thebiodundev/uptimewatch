<?php

namespace App\Services\AdvancedMonitoring;

use Carbon\CarbonImmutable;

final readonly class SslInspectionResult
{
    /**
     * @param  array<int, string>  $sanList
     */
    public function __construct(
        public bool $valid,
        public string $status,
        public ?string $issuer = null,
        public ?string $subject = null,
        public array $sanList = [],
        public ?CarbonImmutable $validFrom = null,
        public ?CarbonImmutable $expiresAt = null,
        public ?string $errorMessage = null,
    ) {}
}
