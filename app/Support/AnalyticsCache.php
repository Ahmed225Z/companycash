<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Invalidation for every cached statistic.
 *
 * Cache tags would be the obvious tool, but the database cache store this
 * project runs on does not support them. Instead every analytics key carries
 * a version number; bumping the version retires the whole generation at once,
 * whatever the store. P3 builds its keys through key().
 */
class AnalyticsCache
{
    public const VERSION_KEY = 'analytics.version';

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    /**
     * Retire every cached statistic. Called by the observers whenever a
     * category or an expense changes.
     */
    public static function bump(): int
    {
        $next = static::version() + 1;

        Cache::forever(self::VERSION_KEY, $next);

        return $next;
    }

    public static function key(string $suffix): string
    {
        return 'analytics.v'.static::version().'.'.$suffix;
    }
}
