<?php

namespace App\Domain\Expenses\Services;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\Metric;
use App\Domain\Expenses\DTOs\Series;
use App\Domain\Expenses\DTOs\SeriesPoint;
use App\Domain\Expenses\DTOs\SpendingPace;
use App\Domain\Expenses\DTOs\TimeTotals;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Support\AnalyticsCache;
use App\Support\Memo;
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
     * The figures that are about categories rather than about time.
     */
    public function categories(): CategoryAnalytics
    {
        return new CategoryAnalytics($this->calculator, app(LimitChecker::class), $this);
    }

    /**
     * The figures about the shape of the spending rather than its size.
     */
    public function patterns(): PatternAnalytics
    {
        return new PatternAnalytics($this->calculator, $this);
    }

    /**
     * Everything the top of the dashboard shows, in one pass.
     */
    public function timeTotals(?ExpenseCategory $category = null): TimeTotals
    {
        return new TimeTotals(
            today: $this->today($category),
            yesterday: $this->yesterday($category),
            thisWeek: $this->thisWeek($category),
            thisMonth: $this->thisMonth($category),
            thisYear: $this->thisYear($category),
            allTime: $this->allTime($category),
            lastThirtyDays: $this->lastThirtyDays($category),
            lastSixMonths: $this->lastSixMonths($category),
            lastTwelveMonths: $this->lastTwelveMonths($category),
        );
    }

    /**
     * Spending today, against yesterday.
     */
    public function today(?ExpenseCategory $category = null): Metric
    {
        return $this->spending(DatePreset::Today->range(), $category);
    }

    /**
     * Spending yesterday, against the day before.
     */
    public function yesterday(?ExpenseCategory $category = null): Metric
    {
        return $this->spending(DatePreset::Yesterday->range(), $category);
    }

    /**
     * This week — Saturday to Friday — against last week.
     */
    public function thisWeek(?ExpenseCategory $category = null): Metric
    {
        return $this->spending(DatePreset::ThisWeek->range(), $category);
    }

    /**
     * This month, against last month: the month-on-month figure.
     */
    public function thisMonth(?ExpenseCategory $category = null): Metric
    {
        return $this->spending(DatePreset::ThisMonth->range(), $category);
    }

    /**
     * This fiscal year, against the one before: the year-on-year figure.
     */
    public function thisYear(?ExpenseCategory $category = null): Metric
    {
        return $this->spending(DatePreset::ThisYear->range(), $category);
    }

    /**
     * Everything ever recorded. Nothing to compare it against.
     */
    public function allTime(?ExpenseCategory $category = null): Metric
    {
        return $this->spending(DatePreset::AllTime->range(), $category);
    }

    /**
     * A day per point across the last thirty days.
     */
    public function lastThirtyDays(?ExpenseCategory $category = null): Series
    {
        return $this->dailySeries(DatePreset::Last30Days->range(), $category);
    }

    /**
     * A month per point across the last six months, this one included.
     */
    public function lastSixMonths(?ExpenseCategory $category = null): Series
    {
        return $this->monthlySeries(DatePreset::Last6Months->range(), $category);
    }

    /**
     * A month per point across the last twelve months.
     */
    public function lastTwelveMonths(?ExpenseCategory $category = null): Series
    {
        return $this->monthlySeries(DatePreset::Last12Months->range(), $category);
    }

    /**
     * Any two dates the user picks, against the same length before them.
     */
    public function custom(mixed $from, mixed $to, ?ExpenseCategory $category = null): Metric
    {
        return $this->spending(DateRange::custom($from, $to), $category);
    }

    /**
     * How fast the money is going out this month, and where that lands.
     */
    public function pace(?ExpenseCategory $category = null): SpendingPace
    {
        $month = DatePreset::ThisMonth->range();

        return $this->remember('pace.'.$this->scope($month, $category), function () use ($month, $category) {
            $spent = $this->sum($month, $category);
            $daysInMonth = today()->daysInMonth;
            $daysElapsed = $this->elapsedDays($month);

            $dailyAverage = Money::divide($spent, max(1, $daysElapsed));
            $projection = Money::multiply($dailyAverage, $daysInMonth);

            // The company-wide ceiling applies to the company, not to one
            // branch of the tree.
            $ceiling = $category === null ? $this->monthlyCeiling() : null;

            $remaining = $ceiling === null
                ? null
                : Money::max(Money::ZERO, Money::subtract($ceiling, $spent));

            $overspend = match (true) {
                $ceiling === null => null,
                Money::greaterThan($projection, $ceiling) => Money::subtract($projection, $ceiling),
                default => Money::ZERO,
            };

            return new SpendingPace(
                spentThisMonth: $spent,
                operationsThisMonth: $this->count($month, $category),
                dailyAverage: $dailyAverage,
                monthlyAverage: $this->monthlyAverage(DatePreset::ThisYear->range(), $category),
                averageTransaction: $this->averageTransaction($month, $category),
                projectedMonthTotal: $projection,
                daysElapsed: $daysElapsed,
                daysInMonth: $daysInMonth,
                daysRemaining: max(0, $daysInMonth - $daysElapsed),
                monthlyCeiling: $ceiling,
                remainingAllowance: $remaining,
                projectedOverspend: $overspend,
            );
        });
    }

    /**
     * Spending per day over the days of the period that have passed.
     */
    public function dailyAverage(DateRange $range, ?ExpenseCategory $category = null): string
    {
        return $this->remember('average.daily.'.$this->scope($range, $category), function () use ($range, $category) {
            return Money::divide($this->sum($range, $category), max(1, $this->elapsedDays($range)));
        });
    }

    /**
     * Spending per month over the months of the period that have started.
     */
    public function monthlyAverage(DateRange $range, ?ExpenseCategory $category = null): string
    {
        return $this->remember('average.monthly.'.$this->scope($range, $category), function () use ($range, $category) {
            return Money::divide($this->sum($range, $category), max(1, $this->elapsedMonths($range)));
        });
    }

    /**
     * What one payment costs on average.
     */
    public function averageTransaction(DateRange $range, ?ExpenseCategory $category = null): string
    {
        return $this->remember('average.transaction.'.$this->scope($range, $category), function () use ($range, $category) {
            return Money::divide($this->sum($range, $category), max(1, $this->count($range, $category)));
        });
    }

    /**
     * Spending per day this month — the burn rate.
     */
    public function burnRate(?ExpenseCategory $category = null): string
    {
        return $this->dailyAverage(DatePreset::ThisMonth->range(), $category);
    }

    /**
     * Where this month lands if it carries on at the current rate.
     */
    public function projectedMonthTotal(?ExpenseCategory $category = null): string
    {
        return Money::multiply($this->burnRate($category), today()->daysInMonth);
    }

    /**
     * How many payments were recorded in the period.
     */
    public function operations(DateRange $range, ?ExpenseCategory $category = null): int
    {
        return $this->count($range, $category);
    }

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
            $query = Expense::query()->approved();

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
    public function dailySeries(DateRange $range, ?ExpenseCategory $category = null, bool $rollup = true): Series
    {
        $key = 'series.daily.'.$this->scope($range, $category).($rollup ? '' : '.own');

        return $this->remember($key, function () use ($range, $category, $rollup) {
            if ($range->isUnbounded()) {
                $range = DateRange::custom($this->firstSpendingDay(), today());
            }

            $totals = $this->calculator->dailyTotals($range->start, $range->end, $category, $rollup);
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
    public function monthlySeries(DateRange $range, ?ExpenseCategory $category = null, bool $rollup = true): Series
    {
        $key = 'series.monthly.'.$this->scope($range, $category).($rollup ? '' : '.own');

        return $this->remember($key, function () use ($range, $category, $rollup) {
            if ($range->isUnbounded()) {
                $range = DateRange::custom($this->firstSpendingDay(), today());
            }

            $totals = $this->monthlyTotals($range, $category, $rollup);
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
        $key = AnalyticsCache::key($key);

        /*
         * Held for the request in front of the cache, not instead of it.
         * The store is the database, so a cache *hit* is a query too: a
         * figure two components both show was costing two round trips to
         * the `cache` table to come back identical (D-070). The key
         * carries the generation number, so a write in the middle of a
         * request moves every reader onto a new key rather than onto a
         * stale answer.
         */
        return Memo::once($key, fn () => Cache::remember(
            $key,
            now()->addMinutes(self::TTL_MINUTES),
            $callback,
        ));
    }

    /**
     * Monthly totals keyed by YYYY-MM, grouped by the database.
     *
     * @return array<string, string>
     */
    private function monthlyTotals(DateRange $range, ?ExpenseCategory $category, bool $rollup = true): array
    {
        $query = Expense::query()->approved()
            ->between($range->start, $range->end)
            ->selectRaw('substr(spent_at, 1, 7) as month, SUM(amount) as total')
            ->groupByRaw('substr(spent_at, 1, 7)');

        if ($category !== null) {
            $rollup ? $query->forCategoryTree($category) : $query->forCategory($category);
        }

        return $query->pluck('total', 'month')
            ->map(fn ($total) => Money::of($total))
            ->all();
    }

    /**
     * Days of the period that have actually passed.
     *
     * A period still running is measured against the days gone, not the
     * days it will eventually have — otherwise every average looks low
     * until the month is over.
     */
    private function elapsedDays(DateRange $range): int
    {
        if ($range->isUnbounded()) {
            return max(1, (int) $this->firstSpendingDay()->diffInDays(today()) + 1);
        }

        $until = $range->end->gt(today()) ? today() : $range->end;

        return $until->lt($range->start) ? 0 : (int) $range->start->diffInDays($until) + 1;
    }

    /**
     * Months of the period that have started.
     */
    private function elapsedMonths(DateRange $range): int
    {
        if ($range->isUnbounded()) {
            return max(1, (int) $this->firstSpendingDay()->startOfMonth()->diffInMonths(today()) + 1);
        }

        $until = $range->end->gt(today()) ? today() : $range->end;

        return $until->lt($range->start)
            ? 0
            : (int) $range->start->copy()->startOfMonth()->diffInMonths($until->copy()->startOfMonth()) + 1;
    }

    private function monthlyCeiling(): ?string
    {
        $ceiling = setting('global_monthly_max');

        return $ceiling === null ? null : Money::of($ceiling);
    }

    private function firstSpendingDay(): Carbon
    {
        $earliest = Expense::query()->approved()->min('spent_at');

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
