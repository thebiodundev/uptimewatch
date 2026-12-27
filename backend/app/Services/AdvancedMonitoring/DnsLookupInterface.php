<?php

namespace App\Services\AdvancedMonitoring;

interface DnsLookupInterface
{
    /**
     * Resolve DNS records of a specific type (A, AAAA, CNAME, MX, NS, TXT, CAA) for a domain.
     *
     * @return array{succeeded: bool, records: array<int, string>, error: ?string}
     */
    public function query(string $domain, string $recordType): array;
}
