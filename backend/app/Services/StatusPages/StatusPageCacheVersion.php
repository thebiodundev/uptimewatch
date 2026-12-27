<?php

namespace App\Services\StatusPages;

use Illuminate\Support\Facades\Cache;

class StatusPageCacheVersion
{
    private const CACHE_KEY = 'uptimewatch:status_pages:cache_version';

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
