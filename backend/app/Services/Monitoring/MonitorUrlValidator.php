<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Str;

/**
 * Validates website monitor URLs against SSRF, private networks, and malformed inputs.
 *
 * IMPORTANT FOR STAGE 5:
 * Even though monitor URLs are strictly validated when saved in Stage 4,
 * Stage 5's monitoring engine MUST re-resolve and revalidate DNS and every
 * HTTP redirect destination immediately before issuing outbound requests
 * to defend against DNS rebinding and redirect-based SSRF attacks.
 */
class MonitorUrlValidator
{
    /** @var array<int, string> */
    private const BLOCKED_HOSTNAMES = [
        'localhost',
        'localhost.localdomain',
        'ip6-localhost',
        'ip6-loopback',
        'broadcasthost',
        'metadata',
        'metadata.google.internal',
        'metadata.goog',
        'metadata.azure.com',
        'metadata.packet.net',
        'instance-data',
        'host.docker.internal',
        'gateway.docker.internal',
    ];

    /** @var array<int, string> */
    private const BLOCKED_SUFFIXES = [
        '.localhost',
        '.local',
        '.localdomain',
        '.internal',
        '.home.arpa',
        '.lan',
        '.home',
        '.corp',
        '.intranet',
        '.private',
    ];

    public function __construct(
        private readonly DnsResolver $dnsResolver,
    ) {}

    /**
     * Validate a monitor URL and return an error message on failure, or null when safe.
     */
    public function validate(string $rawUrl): ?string
    {
        try {
            $this->validateAndResolveInternal($rawUrl, (bool) config('monitoring.resolve_dns', true));

            return null;
        } catch (UnsafeMonitorTargetException $exception) {
            return $exception->getMessage();
        }
    }

    /**
     * Strictly validate a monitor URL and immediately resolve + verify DNS A/AAAA records
     * before an outbound HTTP connection is initiated (defends against SSRF & DNS rebinding).
     *
     * @throws UnsafeMonitorTargetException
     */
    public function resolveAndValidate(string $rawUrl): ValidatedEndpoint
    {
        return $this->validateAndResolveInternal($rawUrl, true);
    }

    /**
     * @throws UnsafeMonitorTargetException
     */
    private function validateAndResolveInternal(string $rawUrl, bool $resolveDns): ValidatedEndpoint
    {
        $url = trim($rawUrl);

        if ($url === '' || strlen($url) > 2048) {
            throw new UnsafeMonitorTargetException('The website URL must be between 1 and 2048 characters.');
        }

        if (preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            throw new UnsafeMonitorTargetException('The website URL contains invalid characters or whitespace.');
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new UnsafeMonitorTargetException('Enter a valid HTTP or HTTPS URL.');
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            throw new UnsafeMonitorTargetException('The website URL is malformed.');
        }

        $scheme = Str::lower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UnsafeMonitorTargetException('Only HTTP and HTTPS URLs are allowed.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeMonitorTargetException('URLs with embedded credentials are not allowed.');
        }

        $defaultPort = $scheme === 'https' ? 443 : 80;
        $port = isset($parts['port']) ? (int) $parts['port'] : $defaultPort;

        if (isset($parts['port'])) {
            $allowedPorts = config('monitoring.allowed_ports', [80, 443]);
            if (! in_array($port, $allowedPorts, true)) {
                throw new UnsafeMonitorTargetException('Only standard HTTP (80) and HTTPS (443) ports are allowed.');
            }
        }

        $rawHost = (string) ($parts['host'] ?? '');
        if ($rawHost === '') {
            throw new UnsafeMonitorTargetException('The website URL must include a valid hostname.');
        }

        $host = Str::lower(trim($rawHost, '[]'));
        $hostWithoutTrailingDot = rtrim($host, '.');

        if ($hostWithoutTrailingDot === '') {
            throw new UnsafeMonitorTargetException('The website URL must include a valid hostname.');
        }

        if (in_array($hostWithoutTrailingDot, self::BLOCKED_HOSTNAMES, true)) {
            throw new UnsafeMonitorTargetException('Localhost and internal hostnames are not allowed.');
        }

        foreach (self::BLOCKED_SUFFIXES as $suffix) {
            if (Str::endsWith($hostWithoutTrailingDot, $suffix)) {
                throw new UnsafeMonitorTargetException('Internal and local network hostnames are not allowed.');
            }
        }

        // Reject IP literals in decimal/octal/hex/shortened forms (e.g. 2130706433, 0x7f000001, 127.1)
        if ($this->looksLikeObfuscatedIp($hostWithoutTrailingDot)) {
            throw new UnsafeMonitorTargetException('Numeric or obfuscated IP hostnames are not allowed.');
        }

        if (filter_var($hostWithoutTrailingDot, FILTER_VALIDATE_IP) !== false) {
            if (! $this->isPublicIp($hostWithoutTrailingDot)) {
                throw new UnsafeMonitorTargetException('Private, loopback, link-local, or reserved IP addresses are not allowed.');
            }

            return new ValidatedEndpoint(
                url: $url,
                scheme: $scheme,
                host: $hostWithoutTrailingDot,
                port: $port,
                pinnedIp: $hostWithoutTrailingDot,
                resolvedIps: [$hostWithoutTrailingDot],
            );
        }

        if (! $this->isValidPublicHostname($hostWithoutTrailingDot)) {
            throw new UnsafeMonitorTargetException('Enter a valid public domain hostname.');
        }

        if (! $resolveDns) {
            return new ValidatedEndpoint(
                url: $url,
                scheme: $scheme,
                host: $hostWithoutTrailingDot,
                port: $port,
                pinnedIp: '',
                resolvedIps: [],
            );
        }

        $resolvedIps = $this->dnsResolver->resolveIps($hostWithoutTrailingDot);

        if ($resolvedIps === []) {
            throw new UnsafeMonitorTargetException('The hostname could not be resolved via DNS.');
        }

        foreach ($resolvedIps as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new UnsafeMonitorTargetException('The hostname resolves to a private, loopback, or reserved IP address.');
            }
        }

        return new ValidatedEndpoint(
            url: $url,
            scheme: $scheme,
            host: $hostWithoutTrailingDot,
            port: $port,
            pinnedIp: $resolvedIps[0],
            resolvedIps: $resolvedIps,
        );
    }

    public function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 4) {
            return ! $this->isBlockedIpv4($packed);
        }

        if (strlen($packed) === 16) {
            return ! $this->isBlockedIpv6($packed);
        }

        return false;
    }

    private function isBlockedIpv4(string $packed): bool
    {
        $bytes = array_values(unpack('C4', $packed) ?: []);
        if (count($bytes) !== 4) {
            return true;
        }

        [$a, $b, $c] = $bytes;

        return match (true) {
            $a === 0 => true,                                  // 0.0.0.0/8
            $a === 10 => true,                                 // 10.0.0.0/8 (RFC 1918)
            $a === 100 && $b >= 64 && $b <= 127 => true,       // 100.64.0.0/10 (CGNAT)
            $a === 127 => true,                                // 127.0.0.0/8 (loopback)
            $a === 169 && $b === 254 => true,                  // 169.254.0.0/16 (link-local / metadata)
            $a === 172 && $b >= 16 && $b <= 31 => true,        // 172.16.0.0/12 (RFC 1918)
            $a === 192 && $b === 0 && $c === 0 => true,        // 192.0.0.0/24
            $a === 192 && $b === 0 && $c === 2 => true,        // 192.0.2.0/24 (TEST-NET-1)
            $a === 192 && $b === 168 => true,                  // 192.168.0.0/16 (RFC 1918)
            $a === 198 && ($b === 18 || $b === 19) => true,    // 198.18.0.0/15 (benchmark)
            $a === 198 && $b === 51 && $c === 100 => true,     // 198.51.100.0/24 (TEST-NET-2)
            $a === 203 && $b === 0 && $c === 113 => true,      // 203.0.113.0/24 (TEST-NET-3)
            $a >= 224 => true,                                 // 224.0.0.0/4 multicast + 240.0.0.0/4 reserved
            default => false,
        };
    }

    private function isBlockedIpv6(string $packed): bool
    {
        $hex = bin2hex($packed);

        // Unspecified (::) and loopback (::1)
        if ($hex === str_repeat('0', 32) || $hex === str_repeat('0', 31).'1') {
            return true;
        }

        // IPv4-mapped IPv6 (::ffff:0:0/96) and deprecated IPv4-compatible (::/96)
        if (str_starts_with($hex, '00000000000000000000ffff') || str_starts_with($hex, '000000000000000000000000')) {
            $ipv4Packed = substr($packed, 12, 4);

            return $this->isBlockedIpv4($ipv4Packed);
        }

        // NAT64 well-known prefix (64:ff9b::/96) encapsulating IPv4
        if (str_starts_with($hex, '0064ff9b0000000000000000')) {
            return true;
        }

        // 6to4 (2002::/16) and Teredo (2001:0000::/32) tunneling ranges
        if (str_starts_with($hex, '2002') || str_starts_with($hex, '20010000')) {
            return true;
        }

        $firstByte = ord($packed[0]);
        $secondByte = ord($packed[1]);

        // Unique local addresses fc00::/7
        if (($firstByte & 0xFE) === 0xFC) {
            return true;
        }

        // Link-local fe80::/10 and deprecated site-local fec0::/10
        if ($firstByte === 0xFE && (($secondByte & 0xC0) === 0x80 || ($secondByte & 0xC0) === 0xC0)) {
            return true;
        }

        // Multicast ff00::/8
        if ($firstByte === 0xFF) {
            return true;
        }

        // Documentation 2001:db8::/32
        if (str_starts_with($hex, '20010db8')) {
            return true;
        }

        return false;
    }

    private function looksLikeObfuscatedIp(string $host): bool
    {
        // Reject integer-only hosts (e.g. 2130706433) or hex hosts (e.g. 0x7f000001)
        if (preg_match('/^(0x[0-9a-f]+|\d+)$/i', $host) === 1) {
            return true;
        }

        // Reject dotted numeric hosts that aren't standard 4-octet decimal IPv4 (e.g. 127.1, 0177.0.0.1, 0x7f.0.0.1)
        if (preg_match('/^[0-9a-fx.]+$/i', $host) === 1 && str_contains($host, '.')) {
            $segments = explode('.', $host);
            $allNumericLike = true;

            foreach ($segments as $segment) {
                if (preg_match('/^(0x[0-9a-f]+|\d+)$/i', $segment) !== 1) {
                    $allNumericLike = false;
                    break;
                }
            }

            if ($allNumericLike) {
                if (count($segments) !== 4) {
                    return true;
                }

                foreach ($segments as $segment) {
                    if (str_starts_with(Str::lower($segment), '0x') || (strlen($segment) > 1 && str_starts_with($segment, '0'))) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private function isValidPublicHostname(string $host): bool
    {
        if (strlen($host) > 253 || ! str_contains($host, '.')) {
            return false;
        }

        $labels = explode('.', $host);
        $tld = end($labels);

        if (! is_string($tld) || preg_match('/^([a-z]{2,63}|xn--[a-z0-9-]{2,59})$/i', $tld) !== 1) {
            return false;
        }

        foreach ($labels as $label) {
            if ($label === '' || strlen($label) > 63) {
                return false;
            }

            if (preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $label) !== 1) {
                return false;
            }
        }

        return true;
    }
}
