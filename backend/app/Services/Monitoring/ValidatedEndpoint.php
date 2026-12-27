<?php

namespace App\Services\Monitoring;

final readonly class ValidatedEndpoint
{
    /**
     * @param  array<int, string>  $resolvedIps
     */
    public function __construct(
        public string $url,
        public string $scheme,
        public string $host,
        public int $port,
        public string $pinnedIp,
        public array $resolvedIps,
    ) {}
}
