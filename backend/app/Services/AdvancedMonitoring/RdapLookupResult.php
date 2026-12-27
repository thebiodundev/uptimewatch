<?php

namespace App\Services\AdvancedMonitoring;

use Carbon\CarbonImmutable;

final readonly class RdapLookupResult
{
    /**
     * @param  array<int, string>  $statuses
     */
    public function __construct(
        public bool $succeeded,
        public ?CarbonImmutable $expiresAt = null,
        public ?string $registrar = null,
        public array $statuses = [],
        public ?string $errorMessage = null,
    ) {}
}
