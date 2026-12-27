<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value'])]
class Setting extends Model
{
    public const KEY_GLOBAL_SLA_TARGET = 'global_sla_target_percent';

    public static function getValue(string $key, ?string $default = null): ?string
    {
        $record = self::query()->where('key', $key)->first();

        return $record?->value ?? $default;
    }

    public static function setValue(string $key, ?string $value): self
    {
        return self::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value],
        );
    }

    public static function globalSlaTarget(): float
    {
        $raw = self::getValue(self::KEY_GLOBAL_SLA_TARGET);
        if ($raw === null || ! is_numeric($raw)) {
            return (float) config('reports.default_sla_target', 99.9);
        }

        $value = (float) $raw;
        $min = (float) config('reports.min_sla_target', 50.0);
        $max = (float) config('reports.max_sla_target', 99.999);

        if ($value < $min || $value > $max) {
            return (float) config('reports.default_sla_target', 99.9);
        }

        return round($value, 3);
    }

    public static function setGlobalSlaTarget(float $target): float
    {
        $normalized = round($target, 3);
        self::setValue(self::KEY_GLOBAL_SLA_TARGET, number_format($normalized, 3, '.', ''));

        return $normalized;
    }
}
