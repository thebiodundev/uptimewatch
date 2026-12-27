<?php

namespace App\Services\AdvancedMonitoring;

use Illuminate\Support\Str;

class NativeDnsLookup implements DnsLookupInterface
{
    /**
     * @return array{succeeded: bool, records: array<int, string>, error: ?string}
     */
    public function query(string $domain, string $recordType): array
    {
        $type = strtoupper(trim($recordType));
        $dnsType = match ($type) {
            'A' => DNS_A,
            'AAAA' => DNS_AAAA,
            'CNAME' => DNS_CNAME,
            'MX' => DNS_MX,
            'NS' => DNS_NS,
            'TXT' => DNS_TXT,
            'CAA' => defined('DNS_CAA') ? DNS_CAA : null,
            default => null,
        };

        if ($dnsType === null) {
            return [
                'succeeded' => false,
                'records' => [],
                'error' => "DNS record type {$type} is not supported on this host.",
            ];
        }

        $cleanDomain = rtrim(Str::lower(trim($domain)), '.');
        $raw = @dns_get_record($cleanDomain, $dnsType);

        if ($raw === false) {
            return [
                'succeeded' => false,
                'records' => [],
                'error' => "DNS resolution failed for {$cleanDomain} ({$type}).",
            ];
        }

        $values = [];
        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $value = match ($type) {
                'A' => isset($entry['ip']) && is_string($entry['ip']) ? $entry['ip'] : null,
                'AAAA' => isset($entry['ipv6']) && is_string($entry['ipv6']) ? $entry['ipv6'] : null,
                'CNAME', 'NS' => isset($entry['target']) && is_string($entry['target']) ? $entry['target'] : null,
                'MX' => isset($entry['target']) && is_string($entry['target'])
                    ? ((isset($entry['pri']) ? ((int) $entry['pri']).' ' : '').$entry['target'])
                    : null,
                'TXT' => isset($entry['txt']) && is_string($entry['txt']) ? $entry['txt'] : null,
                'CAA' => isset($entry['tag'], $entry['value'])
                    ? ((int) ($entry['flags'] ?? 0)).' '.$entry['tag'].' '.$entry['value']
                    : null,
                default => null,
            };

            if ($value !== null && trim($value) !== '') {
                $values[] = $value;
            }
        }

        return [
            'succeeded' => true,
            'records' => $values,
            'error' => null,
        ];
    }
}
