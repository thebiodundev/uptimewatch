<?php

namespace App\Services\AdvancedMonitoring;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class HttpRdapClient implements RdapClientInterface
{
    /** @var array<string, string> */
    private const TLD_ENDPOINTS = [
        'com' => 'https://rdap.verisign.com/com/v1/domain/',
        'net' => 'https://rdap.verisign.com/net/v1/domain/',
        'org' => 'https://rdap.publicinterestregistry.org/rdap/domain/',
        'io' => 'https://rdap.nic.io/domain/',
        'dev' => 'https://rdap.nic.google/domain/',
        'app' => 'https://rdap.nic.google/domain/',
        'co' => 'https://rdap.nic.co/domain/',
        'ai' => 'https://rdap.nic.ai/domain/',
        'info' => 'https://rdap.afilias.net/rdap/afilias/domain/',
        'xyz' => 'https://rdap.centralnic.com/xyz/domain/',
        'me' => 'https://rdap.identitydigital.services/rdap/domain/',
        'uk' => 'https://rdap.nominet.uk/uk/domain/',
    ];

    public function lookup(string $domain, bool $bypassCache = false): RdapLookupResult
    {
        $normalized = strtolower(trim($domain, ". \t\n\r"));
        $cacheKey = 'uptimewatch:rdap:'.hash('sha256', $normalized);

        if (! $bypassCache && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if ($cached instanceof RdapLookupResult) {
                return $cached;
            }
        }

        $result = $this->fetchFromRdap($normalized);

        if ($result->succeeded) {
            Cache::put($cacheKey, $result, now()->addHours(6));
        } else {
            Cache::put($cacheKey, $result, now()->addMinutes(15));
        }

        return $result;
    }

    private function fetchFromRdap(string $domain): RdapLookupResult
    {
        $parts = explode('.', $domain);
        $tld = end($parts) ?: '';
        $base = self::TLD_ENDPOINTS[$tld] ?? 'https://rdap.org/domain/';
        $url = $base.rawurlencode($domain);

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->acceptJson()
                ->withHeaders(['User-Agent' => 'UptimeWatch-RDAP/1.0'])
                ->get($url);

            if ($response->status() === 429) {
                return new RdapLookupResult(
                    succeeded: false,
                    errorMessage: 'RDAP registry rate limit reached. Try refreshing later.',
                );
            }

            if ($response->status() === 404) {
                return new RdapLookupResult(
                    succeeded: false,
                    errorMessage: 'Domain registration record not found in RDAP registry.',
                );
            }

            if (! $response->successful()) {
                return new RdapLookupResult(
                    succeeded: false,
                    errorMessage: "RDAP registry returned HTTP {$response->status()}.",
                );
            }

            $json = $response->json();
            if (! is_array($json)) {
                return new RdapLookupResult(
                    succeeded: false,
                    errorMessage: 'RDAP registry returned an unreadable response.',
                );
            }

            return $this->parseRdapJson($json);
        } catch (Throwable) {
            return new RdapLookupResult(
                succeeded: false,
                errorMessage: 'Unable to reach RDAP registry within timeout.',
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function parseRdapJson(array $data): RdapLookupResult
    {
        $expiresAt = null;
        foreach (($data['events'] ?? []) as $event) {
            if (! is_array($event)) {
                continue;
            }
            $action = strtolower((string) ($event['eventAction'] ?? ''));
            if (in_array($action, ['expiration', 'registrar expiration', 'expiry'], true) && ! empty($event['eventDate'])) {
                try {
                    $expiresAt = CarbonImmutable::parse((string) $event['eventDate'])->utc();
                    break;
                } catch (Throwable) {
                    // Ignore malformed RDAP date
                }
            }
        }

        $registrar = null;
        foreach (($data['entities'] ?? []) as $entity) {
            if (! is_array($entity)) {
                continue;
            }
            $roles = array_map('strtolower', is_array($entity['roles'] ?? null) ? $entity['roles'] : []);
            if (! in_array('registrar', $roles, true)) {
                continue;
            }
            $vcard = $entity['vcardArray'][1] ?? [];
            if (is_array($vcard)) {
                foreach ($vcard as $prop) {
                    if (is_array($prop) && ($prop[0] ?? null) === 'fn' && is_string($prop[3] ?? null)) {
                        $registrar = substr(trim($prop[3]), 0, 250);
                        break 2;
                    }
                }
            }
            if (isset($entity['handle']) && is_string($entity['handle'])) {
                $registrar = substr(trim($entity['handle']), 0, 250);
                break;
            }
        }

        $statuses = [];
        if (is_array($data['status'] ?? null)) {
            foreach ($data['status'] as $st) {
                if (is_string($st) && trim($st) !== '') {
                    $statuses[] = substr(trim($st), 0, 64);
                }
            }
        }

        return new RdapLookupResult(
            succeeded: true,
            expiresAt: $expiresAt,
            registrar: $registrar,
            statuses: array_slice(array_values(array_unique($statuses)), 0, 12),
        );
    }
}
