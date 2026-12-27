<?php

namespace App\Services\Monitoring;

interface DnsResolver
{
    /**
     * Resolve A and AAAA IP addresses for a hostname.
     *
     * @return array<int, string>
     */
    public function resolveIps(string $hostname): array;
}
