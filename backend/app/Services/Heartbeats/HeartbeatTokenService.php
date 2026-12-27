<?php

namespace App\Services\Heartbeats;

class HeartbeatTokenService
{
    public const TOKEN_PREFIX = 'uwhb_';

    public const TOKEN_HEX_LENGTH = 48; // 192 bits of cryptographic entropy

    /**
     * Generate a new cryptographically secure random heartbeat token and its SHA-256 hash.
     *
     * @return array{plain: string, hash: string, prefix: string}
     */
    public function generateToken(): array
    {
        $plain = self::TOKEN_PREFIX.bin2hex(random_bytes(self::TOKEN_HEX_LENGTH / 2));

        return [
            'plain' => $plain,
            'hash' => $this->hash($plain),
            'prefix' => substr($plain, 0, 11), // e.g. "uwhb_a1b2c3" (non-secret display identifier)
        ];
    }

    public function generatePublicId(): string
    {
        return 'hb_'.bin2hex(random_bytes(8));
    }

    public function hash(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    public function isValidFormat(string $token): bool
    {
        return preg_match('/^uwhb_[a-f0-9]{48}$/', $token) === 1;
    }

    public function matchesHash(string $storedHash, string $plainToken): bool
    {
        return hash_equals($storedHash, $this->hash($plainToken));
    }

    public function buildEndpointPath(string $plainToken): string
    {
        return '/api/v1/heartbeat/'.$plainToken;
    }

    public function buildPublicEndpointUrl(string $plainToken): string
    {
        $base = rtrim((string) config('app.url', 'http://localhost:8000'), '/');

        return $base.$this->buildEndpointPath($plainToken);
    }
}
