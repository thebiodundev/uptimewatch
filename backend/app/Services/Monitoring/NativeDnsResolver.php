<?php

namespace App\Services\Monitoring;

class NativeDnsResolver implements DnsResolver
{
    /**
     * @return array<int, string>
     */
    public function resolveIps(string $hostname): array
    {
        $ips = [];

        $aRecords = @dns_get_record($hostname, DNS_A);
        if (is_array($aRecords)) {
            foreach ($aRecords as $record) {
                if (isset($record['ip']) && is_string($record['ip'])) {
                    $ips[] = $record['ip'];
                }
            }
        }

        $aaaaRecords = @dns_get_record($hostname, DNS_AAAA);
        if (is_array($aaaaRecords)) {
            foreach ($aaaaRecords as $record) {
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
