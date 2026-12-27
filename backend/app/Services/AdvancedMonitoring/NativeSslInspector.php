<?php

namespace App\Services\AdvancedMonitoring;

use App\Models\SslMonitor;
use App\Services\Monitoring\MonitorUrlValidator;
use App\Services\Monitoring\UnsafeMonitorTargetException;
use Carbon\CarbonImmutable;

class NativeSslInspector implements SslInspectorInterface
{
    public function __construct(
        private readonly MonitorUrlValidator $urlValidator,
    ) {}

    /**
     * Inspect an HTTPS host's SSL/TLS certificate safely.
     * Reuses MonitorUrlValidator (SSRF & DNS rebinding protection) and NEVER disables TLS verification.
     */
    public function inspect(string $hostname, int $port = 443, int $timeoutSeconds = 10): SslInspectionResult
    {
        $url = $port === 443 ? "https://{$hostname}" : "https://{$hostname}:{$port}";

        try {
            $endpoint = $this->urlValidator->resolveAndValidate($url);
        } catch (UnsafeMonitorTargetException $exception) {
            return new SslInspectionResult(
                valid: false,
                status: SslMonitor::STATUS_ERROR,
                errorMessage: $exception->getMessage(),
            );
        }

        $targetIp = str_contains($endpoint->pinnedIp, ':')
            ? "[{$endpoint->pinnedIp}]"
            : $endpoint->pinnedIp;

        $context = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $endpoint->host,
                'SNI_enabled' => true,
                'allow_self_signed' => false,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $timeout = max(2, min(15, $timeoutSeconds));

        $socket = @stream_socket_client(
            "ssl://{$targetIp}:{$endpoint->port}",
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context,
        );

        if ($socket === false) {
            $lower = strtolower($errstr);
            $status = SslMonitor::STATUS_ERROR;
            $cleanError = 'TLS connection failed.';

            if (str_contains($lower, 'expired')) {
                $status = SslMonitor::STATUS_EXPIRED;
                $cleanError = 'SSL certificate has expired.';
            } elseif (str_contains($lower, 'did not match') || str_contains($lower, 'cn_match') || str_contains($lower, 'peer name')) {
                $status = SslMonitor::STATUS_INVALID;
                $cleanError = 'SSL certificate hostname mismatch.';
            } elseif (str_contains($lower, 'verify') || str_contains($lower, 'self signed') || str_contains($lower, 'certificate')) {
                $status = SslMonitor::STATUS_INVALID;
                $cleanError = 'SSL certificate verification failed (untrusted or invalid certificate chain).';
            } elseif (str_contains($lower, 'timed out')) {
                $cleanError = "TLS handshake timed out after {$timeout}s.";
            }

            return new SslInspectionResult(
                valid: false,
                status: $status,
                errorMessage: $cleanError,
            );
        }

        try {
            $params = stream_context_get_params($socket);
            $peerCert = $params['options']['ssl']['peer_certificate'] ?? null;

            if ($peerCert === null) {
                return new SslInspectionResult(
                    valid: false,
                    status: SslMonitor::STATUS_INVALID,
                    errorMessage: 'Peer did not present an X.509 certificate.',
                );
            }

            $parsed = @openssl_x509_parse($peerCert);
            if (! is_array($parsed)) {
                return new SslInspectionResult(
                    valid: false,
                    status: SslMonitor::STATUS_INVALID,
                    errorMessage: 'Unable to parse X.509 certificate metadata.',
                );
            }

            $issuer = $this->formatDistinguishedName($parsed['issuer'] ?? []);
            $subject = $this->formatDistinguishedName($parsed['subject'] ?? []);
            $sanList = $this->extractSanList($parsed['extensions']['subjectAltName'] ?? null);
            $validFrom = isset($parsed['validFrom_time_t'])
                ? CarbonImmutable::createFromTimestampUTC((int) $parsed['validFrom_time_t'])
                : null;
            $expiresAt = isset($parsed['validTo_time_t'])
                ? CarbonImmutable::createFromTimestampUTC((int) $parsed['validTo_time_t'])
                : null;

            if ($expiresAt !== null && $expiresAt->isPast()) {
                return new SslInspectionResult(
                    valid: false,
                    status: SslMonitor::STATUS_EXPIRED,
                    issuer: $issuer,
                    subject: $subject,
                    sanList: $sanList,
                    validFrom: $validFrom,
                    expiresAt: $expiresAt,
                    errorMessage: 'SSL certificate has expired.',
                );
            }

            return new SslInspectionResult(
                valid: true,
                status: SslMonitor::STATUS_VALID,
                issuer: $issuer,
                subject: $subject,
                sanList: $sanList,
                validFrom: $validFrom,
                expiresAt: $expiresAt,
            );
        } finally {
            @fclose($socket);
        }
    }

    /**
     * @param  array<string, mixed>  $dn
     */
    private function formatDistinguishedName(array $dn): ?string
    {
        $parts = [];
        foreach (['CN', 'O'] as $key) {
            if (! empty($dn[$key])) {
                $val = is_array($dn[$key]) ? implode(', ', $dn[$key]) : (string) $dn[$key];
                $parts[] = trim($val);
            }
        }

        $joined = trim(implode(' · ', array_unique($parts)));

        return $joined !== '' ? substr($joined, 0, 250) : null;
    }

    /**
     * @return array<int, string>
     */
    private function extractSanList(mixed $sanExtension): array
    {
        if (! is_string($sanExtension) || trim($sanExtension) === '') {
            return [];
        }

        $entries = [];
        foreach (explode(',', $sanExtension) as $part) {
            $trimmed = trim($part);
            if (stripos($trimmed, 'DNS:') === 0) {
                $entries[] = trim(substr($trimmed, 4));
            }
        }

        return array_slice(array_values(array_unique($entries)), 0, 20);
    }
}
