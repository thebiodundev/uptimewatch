<?php

namespace App\Services\StatusPages;

class PublicTextSanitizer
{
    public static function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        // Remove ASCII control chars except newline and tab
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;
        // Strip HTML/XML tags to prevent stored HTML/XSS injection
        $cleaned = strip_tags($cleaned);
        $cleaned = trim($cleaned);

        return $cleaned === '' ? null : $cleaned;
    }

    public static function cleanRequired(string $value, string $fallback = ''): string
    {
        return self::clean($value) ?? $fallback;
    }
}
