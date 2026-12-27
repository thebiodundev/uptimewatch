<?php

namespace App\Services\Monitoring;

class CurlHttpProbeClient implements HttpProbeClient
{
    public function probe(ValidatedEndpoint $endpoint, int $timeoutSeconds): HttpProbeResult
    {
        if (! function_exists('curl_init')) {
            return HttpProbeResult::failed('HTTP probe client is unavailable on this server.');
        }

        $hardMaxTimeout = max(1, (int) config('monitoring.max_timeout_seconds', 30));
        $effectiveTimeout = max(1, min($timeoutSeconds, $hardMaxTimeout));
        $connectTimeout = max(1, min($effectiveTimeout, (int) config('monitoring.connect_timeout_seconds', 10)));
        $maxBodyBytes = max(1, (int) config('monitoring.max_response_bytes', 1024));
        $maxHeaderBytes = max(1024, (int) config('monitoring.max_header_bytes', 16384));
        $userAgent = (string) config('monitoring.user_agent', 'UptimeWatch/1.0 (+self-hosted-uptime-monitor)');

        $handle = curl_init();
        if ($handle === false) {
            return HttpProbeResult::failed('Failed to initialize HTTP request.');
        }

        $headerBytesRead = 0;
        $headerLimitExceeded = false;
        $bodyBytesRead = 0;
        $bodyLimitReached = false;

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
                'Accept: */*',
                'Cache-Control: no-cache',
                'Connection: close',
            ],
            CURLOPT_RESOLVE => [
                "{$endpoint->host}:{$endpoint->port}:{$resolveTarget}",
            ],
            CURLOPT_HEADERFUNCTION => static function ($ch, string $header) use (&$headerBytesRead, &$headerLimitExceeded, $maxHeaderBytes): int {
                $length = strlen($header);
                $headerBytesRead += $length;
                if ($headerBytesRead > $maxHeaderBytes) {
                    $headerLimitExceeded = true;

                    return 0;
                }

                return $length;
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$bodyBytesRead, &$bodyLimitReached, $maxBodyBytes): int {
                $length = strlen($chunk);
                $bodyBytesRead += $length;
                if ($bodyBytesRead >= $maxBodyBytes) {
                    $bodyLimitReached = true;

                    return 0;
                }

                return $length;
            },
        ];

        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'http,https';
        } elseif (defined('CURLOPT_PROTOCOLS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }

        if (defined('CURLOPT_REDIR_PROTOCOLS_STR')) {
            $options[CURLOPT_REDIR_PROTOCOLS_STR] = 'http,https';
        } elseif (defined('CURLOPT_REDIR_PROTOCOLS')) {
            $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }

        curl_setopt_array($handle, $options);

        $startedAt = hrtime(true);
        $executed = curl_exec($handle);
        $elapsedMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        $curlErrno = curl_errno($handle);
        $httpStatus = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        if ($headerLimitExceeded) {
            return HttpProbeResult::failed('Response headers exceeded the maximum safe size limit.', $elapsedMs);
        }

        if ($executed === true || ($bodyLimitReached && $curlErrno === CURLE_WRITE_ERROR && $httpStatus > 0)) {
            if ($httpStatus > 0) {
                return HttpProbeResult::response($httpStatus, $elapsedMs);
            }

            return HttpProbeResult::failed('Remote server returned an empty HTTP response.', $elapsedMs);
        }

        return HttpProbeResult::failed($this->sanitizeCurlError($curlErrno, $effectiveTimeout), $elapsedMs);
    }

    private function sanitizeCurlError(int $errno, int $timeoutSeconds): string
    {
        return match ($errno) {
            CURLE_OPERATION_TIMEDOUT => "Connection timed out after {$timeoutSeconds}s.",
            CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_RESOLVE_PROXY => 'DNS resolution failed for remote host.',
            CURLE_COULDNT_CONNECT => 'Unable to establish TCP connection to remote host.',
            CURLE_SSL_CONNECT_ERROR,
            CURLE_PEER_FAILED_VERIFICATION,
            CURLE_SSL_CERTPROBLEM,
            CURLE_SSL_CIPHER,
            CURLE_SSL_CACERT_BADFILE,
            CURLE_SSL_ISSUER_ERROR => 'TLS/SSL handshake or certificate verification failed.',
            CURLE_GOT_NOTHING => 'Remote server closed the connection without sending a response.',
            CURLE_RECV_ERROR, CURLE_SEND_ERROR => 'Network communication interrupted while reading response.',
            default => 'HTTP connection failed while checking target URL.',
        };
    }
}
