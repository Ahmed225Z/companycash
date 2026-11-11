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
        /*
         * Read once per request. Every analytics key is built from this
         * number, so on the database cache store asking the store for it
         * meant a query per key -- before the figure behind the key had
         * even been looked for (D-070).
         */
        return Memo::once(self::VERSION_KEY, fn () => (int) Cache::get(self::VERSION_KEY, 1));
    }

    /**
     * Retire every cached statistic. Called by the observers whenever a
     * category or an expense changes.
     */
    public static function bump(): int
    {
        $next = static::version() + 1;

        Cache::forever(self::VERSION_KEY, $next);

        // The generation this request has been reading under is gone, so
        // anything built on it has to be asked for again under the new
        // one. Everything downstream keys through key(), which now
        // answers with $next -- this only has to stop version() itself
        // from handing back the number it read a moment ago.
        Memo::forget(self::VERSION_KEY);

        return $next;
    }

    /**
     * The language is part of the key, not just the generation.
     *
     * What is cached here is not only figures: a monthly series carries
     * "أكتوبر 2026" as its label and a category total carries the name in
     * the language it was read in. Without the locale in the key, reading
     * the dashboard in Arabic and then switching to English would leave
     * the charts labelled in Arabic until somebody saved an expense
     * (D-042).
     */
    public static function key(string $suffix): string
    {
        return 'analytics.v'.static::version().'.'.app()->getLocale().'.'.$suffix;
    }
}
