<?php

namespace App\Domain\Expenses\Services;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\Metric;
use App\Domain\Expenses\DTOs\Series;
use App\Domain\Expenses\DTOs\SeriesPoint;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Support\AnalyticsCache;
use App\Support\Money;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The figures behind the dashboard.
 *
 * Every answer is a typed object rather than a loose array, every total
 * is summed by the database, and every result is cached under the current
 * analytics generation — so saving an expense retires the lot at once
 * (see App\Support\AnalyticsCache).
 *
 * This class carries the plumbing the individual metrics are built on:
 * the cache, the comparison against the period before, and the grouped
 * series. The metrics themselves follow in P3.2 onwards.
 */
class AnalyticsService
{
    /**
     * Cached figures are retired by generation, not by age. The lifetime
     * only stops retired keys lingering in the cache table.
     */
    public const TTL_MINUTES = 60;

    public function __construct(private readonly ExpenseCalculator $calculator) {}

    /**
     * Total spending in a period, with the period before it for contrast.
     */
    public function spending(DateRange $range, ?ExpenseCategory $category = null): Metric
    {
        return $this->remember('spending.'.$this->scope($range, $category), function () use ($range, $category) {
            $previous = $range->previous();

            return Metric::of(
                value: $this->sum($range, $category),
                previous: $previous === null ? null : $this->sum($previous, $category),
                count: $this->count($range, $category),
            );
        });
    }

    /**
     * Spending in a period, with nothing to compare it against.
     */
    public function sum(DateRange $range, ?ExpenseCategory $category = null): string
    {
        return $this->remember('sum.'.$this->scope($range, $category), function () use ($range, $category) {
            if ($category !== null) {
                return $this->calculator->rollup($category, $range->start, $range->end);
            }

            return $this->calculator->total($range->start, $range->end);
        });
    }

    public function count(DateRange $range, ?ExpenseCategory $category = null): int
    {
        return $this->remember('count.'.$this->scope($range, $category), function () use ($range, $category) {
            $query = Expense::query();

            if (! $range->isUnbounded()) {
                $query->between($range->start, $range->end);
            }

            if ($category !== null) {
                $query->forCategoryTree($category);
            }

            return $query->count();
        });
    }

    /**
     * A point per day across the period, including the days nothing was
     * spent — a chart with holes in it reads as missing data.
     */
    public function dailySeries(DateRange $range, ?ExpenseCategory $category = null): Series
    {
        return $this->remember('series.daily.'.$this->scope($range, $category), function () use ($range, $category) {
            if ($range->isUnbounded()) {
                $range = DateRange::custom($this->firstSpendingDay(), today());
            }

            $totals = $this->calculator->dailyTotals($range->start, $range->end, $category);
            $points = [];

            for ($day = $range->start->copy(); $day->lte($range->end); $day->addDay()) {
                $key = $day->toDateString();

                $points[] = new SeriesPoint(
                    key: $key,
                    label: $day->translatedFormat('j M'),
                    value: $totals[$key] ?? Money::ZERO,
                );
            }

            return Series::of($points);
        });
    }

    /**
     * A point per month across the period.
     */
    public function monthlySeries(DateRange $range, ?ExpenseCategory $category = null): Series
    {
        return $this->remember('series.monthly.'.$this->scope($range, $category), function () use ($range, $category) {
            if ($range->isUnbounded()) {
                $range = DateRange::custom($this->firstSpendingDay(), today());
            }

            $totals = $this->monthlyTotals($range, $category);
            $points = [];

            for ($month = $range->start->copy()->startOfMonth(); $month->lte($range->end); $month->addMonthNoOverflow()) {
                $key = $month->format('Y-m');

                $points[] = new SeriesPoint(
                    key: $key,
                    label: $month->translatedFormat('M Y'),
                    value: $totals[$key] ?? Money::ZERO,
                );
            }

            return Series::of($points);
        });
    }

    /**
     * Run a query once per analytics generation.
     *
     * Everything public here goes through this, so a screen that asks for
     * the same figure five times still costs one query.
     */
    public function remember(string $key, Closure $callback): mixed
    {
        return Cache::remember(
            AnalyticsCache::key($key),
            now()->addMinutes(self::TTL_MINUTES),
            $callback,
        );
    }

    /**
     * Monthly totals keyed by YYYY-MM, grouped by the database.
     *
     * @return array<string, string>
     */
    private function monthlyTotals(DateRange $range, ?ExpenseCategory $category): array
    {
        $query = Expense::query()
            ->between($range->start, $range->end)
            ->selectRaw('substr(spent_at, 1, 7) as month, SUM(amount) as total')
            ->groupByRaw('substr(spent_at, 1, 7)');

        if ($category !== null) {
            $query->forCategoryTree($category);
        }

        return $query->pluck('total', 'month')
            ->map(fn ($total) => Money::of($total))
            ->all();
    }

    private function firstSpendingDay(): Carbon
    {
        $earliest = Expense::query()->min('spent_at');

        return $earliest === null ? today() : Carbon::parse($earliest)->startOfDay();
    }

    /**
     * The part of a cache key that identifies what was asked for.
     */
    private function scope(DateRange $range, ?ExpenseCategory $category): string
    {
        return $range->key().'.'.($category?->getKey() ?? 'all');
    }
}
