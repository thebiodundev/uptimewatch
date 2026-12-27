<?php

namespace App\Services\AdvancedMonitoring;

use App\Models\ContentMonitor;
use App\Services\Monitoring\MonitorUrlValidator;
use App\Services\Monitoring\UnsafeMonitorTargetException;
use Illuminate\Support\Str;

/**
 * Safely fetches textual web page content with full SSRF / DNS-rebinding defenses:
 * - Immediate DNS resolution and public-IP verification via MonitorUrlValidator.
 * - IP-pinned cURL connection (CURLOPT_RESOLVE) with redirects disabled.
 * - Strict TLS certificate verification enabled.
 * - Safe Content-Type allowlist (rejects binaries, executables, archives, media).
 * - Hard response byte cap (<= 512 KB) enforced during streaming.
 */
class CurlSafeContentFetcher implements SafeContentFetcherInterface
{
    /** @var array<int, string> */
    private const ALLOWED_CONTENT_TYPES = [
        'text/html',
        'text/plain',
        'text/xml',
        'application/xhtml+xml',
        'application/xml',
        'application/json',
        'application/rss+xml',
        'application/atom+xml',
    ];

    public function __construct(
        private readonly MonitorUrlValidator $urlValidator,
    ) {}

    public function fetch(string $url, int $timeoutSeconds, int $maxBytes): ContentFetchResult
    {
        if (! function_exists('curl_init')) {
            return ContentFetchResult::failed('HTTP client is unavailable on this server.');
        }

        try {
            $endpoint = $this->urlValidator->resolveAndValidate($url);
        } catch (UnsafeMonitorTargetException $exception) {
            return ContentFetchResult::failed($exception->getMessage());
        }

        $hardMaxTimeout = max(1, (int) config('monitoring.max_timeout_seconds', 30));
        $effectiveTimeout = max(1, min($timeoutSeconds, $hardMaxTimeout));
        $connectTimeout = max(1, min($effectiveTimeout, (int) config('monitoring.connect_timeout_seconds', 10)));
        $effectiveMaxBytes = max(1024, min($maxBytes, ContentMonitor::MAX_ALLOWED_BYTES));
        $maxHeaderBytes = max(1024, (int) config('monitoring.max_header_bytes', 16384));
        $userAgent = (string) config('monitoring.user_agent', 'UptimeWatch/1.0 (+self-hosted-uptime-monitor)');

        $handle = curl_init();
        if ($handle === false) {
            return ContentFetchResult::failed('Failed to initialize HTTP content fetch.');
        }

        $headerBytesRead = 0;
        $headerLimitExceeded = false;
        $detectedContentType = null;
        $rejectedContentType = false;
        $body = '';
        $bodyBytesRead = 0;
        $sizeLimitExceeded = false;

        $resolveTarget = str_contains($endpoint->pinnedIp, ':')
            ? "[{$endpoint->pinnedIp}]"
            : $endpoint->pinnedIp;

        $options = [
            CURLOPT_URL => $endpoint->url,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_DNS_CACHE_TIMEOUT => 0,
            CURLOPT_TIMEOUT => $effectiveTimeout,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_COOKIE => '',
            CURLOPT_COOKIEFILE => '',
            CURLOPT_USERAGENT => $userAgent,
            CURLOPT_HTTPHEADER => [
                'Accept: text/html, text/plain, application/xhtml+xml, application/json;q=0.9',
                'Cache-Control: no-cache',
                'Connection: close',
            ],
            CURLOPT_RESOLVE => [
                "{$endpoint->host}:{$endpoint->port}:{$resolveTarget}",
            ],
            CURLOPT_HEADERFUNCTION => function ($ch, string $header) use (
                &$headerBytesRead,
                &$headerLimitExceeded,
                &$detectedContentType,
                &$rejectedContentType,
                $maxHeaderBytes,
            ): int {
                $length = strlen($header);
                $headerBytesRead += $length;
                if ($headerBytesRead > $maxHeaderBytes) {
                    $headerLimitExceeded = true;

                    return 0;
                }

                if (stripos($header, 'content-type:') === 0) {
                    $rawType = trim(substr($header, strlen('content-type:')));
                    $mime = Str::lower(trim(explode(';', $rawType, 2)[0]));
                    $detectedContentType = $mime;
                    if ($mime !== '' && ! self::isAllowedContentType($mime)) {
                        $rejectedContentType = true;

                        return 0;
                    }
                }

                return $length;
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (
                &$body,
                &$bodyBytesRead,
                &$sizeLimitExceeded,
                $effectiveMaxBytes,
            ): int {
                $length = strlen($chunk);
                if (($bodyBytesRead + $length) > $effectiveMaxBytes) {
                    $sizeLimitExceeded = true;

                    return 0;
                }

                $body .= $chunk;
                $bodyBytesRead += $length;

                return $length;
            },
        ];

        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'http,https';
        } elseif (defined('CURLOPT_PROTOCOLS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }

        curl_setopt_array($handle, $options);

        $startedAt = hrtime(true);
        $executed = curl_exec($handle);
        $elapsedMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);
        $httpStatus = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($handle);

        if ($rejectedContentType) {
            return ContentFetchResult::failed(
                "Unsupported or unsafe Content-Type ({$detectedContentType}). Only text/HTML/JSON/XML content is inspected.",
                $httpStatus > 0 ? $httpStatus : null,
                $elapsedMs,
            );
        }

        if ($headerLimitExceeded) {
            return ContentFetchResult::failed('Response headers exceeded maximum safe limit.', $httpStatus > 0 ? $httpStatus : null, $elapsedMs);
        }

        if ($sizeLimitExceeded) {
            return ContentFetchResult::failed(
                'Response body exceeded the configured safe size limit ('.round($effectiveMaxBytes / 1024).' KB).',
                $httpStatus > 0 ? $httpStatus : null,
                $elapsedMs,
            );
        }

        if ($executed !== true) {
            $msg = match ($errno) {
                CURLE_OPERATION_TIMEDOUT => "Content fetch timed out after {$effectiveTimeout}s.",
                CURLE_SSL_CONNECT_ERROR, CURLE_PEER_FAILED_VERIFICATION, CURLE_SSL_CERTPROBLEM => 'TLS certificate verification failed while fetching content.',
                CURLE_COULDNT_CONNECT => 'Unable to establish TCP connection to target host.',
                default => 'HTTP error occurred while fetching website content.',
            };

            return ContentFetchResult::failed($msg, $httpStatus > 0 ? $httpStatus : null, $elapsedMs);
        }

        if ($detectedContentType !== null && $detectedContentType !== '' && ! self::isAllowedContentType($detectedContentType)) {
            return ContentFetchResult::failed(
                "Unsupported or unsafe Content-Type ({$detectedContentType}).",
                $httpStatus > 0 ? $httpStatus : null,
                $elapsedMs,
            );
        }

        return new ContentFetchResult(
            succeeded: true,
            httpStatusCode: $httpStatus > 0 ? $httpStatus : null,
            responseTimeMs: $elapsedMs,
            contentType: $detectedContentType,
            bytesRead: $bodyBytesRead,
            body: $body,
            errorMessage: null,
        );
    }

    public static function isAllowedContentType(string $mime): bool
    {
        $clean = Str::lower(trim(explode(';', $mime, 2)[0]));

        return in_array($clean, self::ALLOWED_CONTENT_TYPES, true);
    }
}
