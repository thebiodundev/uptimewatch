<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\Cache;

class ReportCacheVersion
{
    private const CACHE_KEY = 'uptimewatch:reports:cache_version';

    public static function current(): int
    {
        $value = Cache::get(self::CACHE_KEY);
        if (! is_int($value)) {
            $value = 1;
            Cache::forever(self::CACHE_KEY, $value);
        }

        return $value;
    }

    public static function bump(): int
    {
        $next = self::current() + 1;
        Cache::forever(self::CACHE_KEY, $next);

        return $next;
    }
}
