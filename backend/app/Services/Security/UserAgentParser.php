<?php

namespace App\Services\Security;

class UserAgentParser
{
    /**
     * Extract a safe, non-invasive browser/OS label from a User-Agent string.
     *
     * @return array{browser: string, platform: string, label: string, device_hash: string}
     */
    public static function parse(?string $userAgent): array
    {
        $ua = trim((string) $userAgent);
        if ($ua === '') {
            return [
                'browser' => 'Unknown Browser',
                'platform' => 'Unknown Device',
                'label' => 'Unknown Browser on Unknown Device',
                'device_hash' => hash('sha256', 'unknown|unknown'),
            ];
        }

        $browser = match (true) {
            str_contains($ua, 'Edg/') || str_contains($ua, 'Edge/') => 'Microsoft Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            str_contains($ua, 'curl/') => 'cURL',
            default => 'Browser',
        };

        $platform = match (true) {
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Unknown OS',
        };

        return [
            'browser' => $browser,
            'platform' => $platform,
            'label' => "{$browser} on {$platform}",
            'device_hash' => hash('sha256', strtolower("{$browser}|{$platform}")),
        ];
    }
}
