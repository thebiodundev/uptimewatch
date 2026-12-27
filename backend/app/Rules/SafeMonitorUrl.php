<?php

namespace App\Rules;

use App\Services\Monitoring\MonitorUrlValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeMonitorUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The website URL must be a valid string.');

            return;
        }

        $validator = app(MonitorUrlValidator::class);
        $error = $validator->validate($value);

        if ($error !== null) {
            $fail($error);
        }
    }
}
