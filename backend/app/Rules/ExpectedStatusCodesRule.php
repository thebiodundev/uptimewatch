<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ExpectedStatusCodesRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value) || count($value) === 0) {
            $fail('Provide at least one expected HTTP status code or range (e.g. 200-399).');

            return;
        }

        if (count($value) > 20) {
            $fail('At most 20 expected HTTP status code entries are allowed.');

            return;
        }

        foreach ($value as $entry) {
            if (! is_string($entry) && ! is_int($entry)) {
                $fail('Each expected HTTP status code must be a code (e.g. 200) or range (e.g. 200-399).');

                return;
            }

            $normalized = trim((string) $entry);

            if (preg_match('/^(\d{3})$/', $normalized, $singleMatch) === 1) {
                $code = (int) $singleMatch[1];
                if ($code < 100 || $code > 599) {
                    $fail("HTTP status code {$normalized} must be between 100 and 599.");

                    return;
                }

                continue;
            }

            if (preg_match('/^(\d{3})-(\d{3})$/', $normalized, $rangeMatch) === 1) {
                $start = (int) $rangeMatch[1];
                $end = (int) $rangeMatch[2];

                if ($start < 100 || $end > 599 || $start > $end) {
                    $fail("HTTP status code range {$normalized} is invalid. Ranges must stay within 100-599.");

                    return;
                }

                continue;
            }

            $fail("Invalid HTTP status code entry \"{$normalized}\". Use a 3-digit code (200) or range (200-399).");

            return;
        }
    }
}
