<?php

namespace App\Support;

use Closure;

/**
 * An answer kept for the length of one request.
 *
 * The cache in front of the statistics (AnalyticsCache) decides what has
 * to be *computed* again. This decides what has to be *fetched* again,
 * which is a different question: the dashboard is eleven components that
 * each ask for a different figure, and almost every one of them needs the
 * same handful of rows to work it out — the category tree, the grouped
 * totals for the period, the settings map. Cached or not, each of those
 * was being read from the database once per asker.
 *
 * Two reasons that costs more than it looks like it should:
 *
 * the **cache store is the database** (`CACHE_STORE=database`), so a
 * cache hit is itself a query. Reading one cached figure five times in a
 * request is five round trips to the `cache` table, and `Settings::get()`
 * — which every formatted amount and date on the page calls — was one of
 * them. A dashboard was spending ~2,000 queries on the cache table alone
 * before this class existed (D-070);
 *
 * and a **grouped query is cheap per row but not per call**: one pass
 * over 10,000 expenses to total them by category is good; ten identical
 * passes in one request is not.
 *
 * So this layer sits in front of the cache rather than behind it, and
 * holds nothing beyond the response. It is bound `scoped()`, which is
 * what makes "one request" true even where the process outlives the
 * request: the container drops a scoped instance between requests and
 * between queued jobs, so an export worker does not answer its tenth job
 * from the first job's rows.
 *
 * Staleness is handled by the key and not by this class. Everything that
 * depends on the data keys through AnalyticsCache::key(), which carries
 * the generation number the observers bump on every write — so an action
 * that saves an expense and then re-renders in the same request reads the
 * new figures, because it is asking under a different key.
 */
class Memo
{
    /**
     * @var array<string, mixed>
     */
    private array $values = [];

    /**
     * Resolve a value once, then hand the same one back.
     *
     * Null is a value like any other: a resolver that answers null is not
     * asked again.
     */
    public static function once(string $key, Closure $resolve): mixed
    {
        return static::instance()->remember($key, $resolve);
    }

    public static function forget(string $key): void
    {
        static::instance()->drop($key);
    }

    /**
     * Drop everything. Tests measuring a cold read start here; nothing in
     * the application needs it, because a new request brings a new
     * instance of its own.
     */
    public static function flush(): void
    {
        static::instance()->clear();
    }

    public static function instance(): self
    {
        return app(self::class);
    }

    public function remember(string $key, Closure $resolve): mixed
    {
        if (! array_key_exists($key, $this->values)) {
            $this->values[$key] = $resolve();
        }

        return $this->values[$key];
    }

    public function drop(string $key): void
    {
        unset($this->values[$key]);
    }

    public function clear(): void
    {
        $this->values = [];
    }

    /**
     * How many answers are being held. Only the performance tests ask.
     */
    public function size(): int
    {
        return count($this->values);
    }
}
