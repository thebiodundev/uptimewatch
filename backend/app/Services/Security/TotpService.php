<?php

namespace App\Services\Security;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use PragmaRX\Google2FA\Google2FA;

class TotpService
{
    public const SECRET_LENGTH = 32; // 160 bits of Base32 entropy (RFC 6238 recommended)

    public const CLOCK_DRIFT_WINDOW = 1; // ±30 seconds tolerance

    private Google2FA $google2fa;

    public function __construct()
    {
        $this->google2fa = new Google2FA;
    }

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(self::SECRET_LENGTH);
    }

    public function normalizeCode(string $code): string
    {
        return preg_replace('/\D+/', '', trim($code)) ?? '';
    }

    /**
     * Verify a 6-digit RFC 6238 TOTP code with ±30s clock-drift tolerance and replay prevention.
     *
     * Returns the accepted time-step integer on success (to persist as mfa_last_used_window),
     * or null when the code is invalid or replayed within the same or earlier time-step.
     */
    public function verifyCode(string $secret, string $code, ?int $lastUsedWindow = null): ?int
    {
        $normalized = $this->normalizeCode($code);
        if (strlen($normalized) !== 6) {
            return null;
        }

        $currentCounter = (int) floor(now()->utc()->getTimestamp() / 30);

        $result = $this->google2fa->verifyKeyNewer(
            $secret,
            $normalized,
            $lastUsedWindow ?? 0,
            self::CLOCK_DRIFT_WINDOW,
            $currentCounter,
        );

        if ($result === false || ! is_int($result)) {
            return null;
        }

        return $result;
    }

    /**
     * Generate current valid 6-digit TOTP code for a secret (respects Carbon::setTestNow()).
     */
    public function currentCode(string $secret): string
    {
        $currentCounter = (int) floor(now()->utc()->getTimestamp() / 30);

        return $this->google2fa->oathTotp($secret, $currentCounter);
    }

    public function buildOtpAuthUri(string $issuer, string $accountEmail, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl($issuer, $accountEmail, $secret);
    }

    /**
     * Format Base32 secret into readable 4-character groups for manual entry.
     */
    public function formatManualKey(string $secret): string
    {
        return trim(chunk_split(strtoupper($secret), 4, ' '));
    }

    /**
     * Render a crisp SVG QR code locally as a base64 data URI (zero external QR services).
     */
    public function generateQrSvgDataUri(string $issuer, string $accountEmail, string $secret): string
    {
        $otpAuthUri = $this->buildOtpAuthUri($issuer, $accountEmail, $secret);

        $renderer = new ImageRenderer(
            new RendererStyle(220, 2),
            new SvgImageBackEnd,
        );
        $writer = new Writer($renderer);
        $svg = $writer->writeString($otpAuthUri);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
