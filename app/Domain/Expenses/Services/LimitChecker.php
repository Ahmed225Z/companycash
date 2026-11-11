<?php

namespace App\Domain\Expenses\Services;

use App\Domain\Expenses\DTOs\LimitReport;
use App\Domain\Expenses\Enums\LimitPeriod;
use App\Domain\Expenses\Enums\LimitStatus;
use App\Domain\Expenses\Exceptions\LimitException;
use App\Domain\Expenses\Models\CategoryLimitOverride;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Support\AnalyticsCache;
use App\Support\Memo;
use App\Support\Money;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Where each category stands against its limits.
 *
 * This service reports; it never refuses. An expense that takes a
 * category past its maximum is saved like any other, and the overspend
 * shows up here as a figure the interface keeps displaying. The only
 * thing that can fail is configuring a limit that makes no sense — see
 * ensureOverrideFits().
 */
class LimitChecker
{
    public function __construct(private readonly ExpenseCalculator $calculator) {}

    /**
     * Where one category stands today, or on any other day.
     */
    public function check(ExpenseCategory $category, DateTimeInterface|string|null $on = null): LimitReport
    {
        $on = $this->day($on);
        [$start, $end] = $this->periodRange($category->limit_period, $on);

        $override = CategoryLimitOverride::query()
            ->where('expense_category_id', $category->getKey())
            ->inForce($on)
            ->first();

        $spent = $category->limit_includes_children
            ? $this->calculator->rollup($category, $start, $end)
            : $this->calculator->own($category, $start, $end);

        return $this->report($category, $spent, $override, $start, $end);
    }

    /**
     * Where every category with a limit stands, keyed by category id.
     *
     * Categories are grouped by their period so the totals are fetched
     * once per distinct window — four at most — rather than once per
     * category.
     *
     * @return Collection<int, LimitReport>
     */
    public function checkAll(DateTimeInterface|string|null $on = null): Collection
    {
        $on = $this->day($on);

        /*
         * Three places on a page ask this: the banner over the screen,
         * the bell in the topbar, and whichever card is ranking
         * categories by how close they are to their ceiling. It is the
         * same question with the same answer, so it is read once per
         * request (D-070).
         */
        return Memo::once(
            AnalyticsCache::key('limits.check-all.'.$on->toDateString()),
            fn () => $this->readAll($on),
        );
    }

    /**
     * @return Collection<int, LimitReport>
     */
    private function readAll(Carbon $on): Collection
    {
        $categories = ExpenseCategory::query()
            ->where(fn ($query) => $query->whereNotNull('min_limit')->orWhereNotNull('max_limit'))
            ->get();

        $overridden = CategoryLimitOverride::query()->inForce($on)->get();

        // A category with no limits of its own still needs a report while an
        // override is giving it some.
        $missing = $overridden->pluck('expense_category_id')
            ->diff($categories->pluck('id'))
            ->all();

        if ($missing !== []) {
            $categories = $categories->concat(ExpenseCategory::query()->findMany($missing));
        }

        $reports = collect();

        foreach ($categories->groupBy(fn (ExpenseCategory $category) => $category->limit_period->value) as $periodValue => $group) {
            [$start, $end] = $this->periodRange(LimitPeriod::from($periodValue), $on);

            $rollups = $group->contains(fn (ExpenseCategory $category) => $category->limit_includes_children)
                ? $this->calculator->rollupMany($start, $end)
                : [];

            $owns = $group->contains(fn (ExpenseCategory $category) => ! $category->limit_includes_children)
                ? $this->calculator->ownMany($start, $end)
                : [];

            foreach ($group as $category) {
                $spent = $category->limit_includes_children
                    ? ($rollups[$category->getKey()] ?? Money::ZERO)
                    : ($owns[$category->getKey()] ?? Money::ZERO);

                $reports[$category->getKey()] = $this->report(
                    $category,
                    $spent,
                    $overridden->firstWhere('expense_category_id', $category->getKey()),
                    $start,
                    $end,
                );
            }
        }

        return $reports;
    }

    /**
     * Everything worth telling the user after money lands in a category.
     *
     * The category itself and every parent above it, because a parent's
     * limit counts the whole branch — a child's expense is what usually
     * pushes a parent past its ceiling.
     *
     * @return Collection<int, LimitReport>
     */
    public function warningsFor(ExpenseCategory $category, DateTimeInterface|string|null $on = null): Collection
    {
        $ids = [$category->getKey(), ...$category->ancestorIds()];

        return ExpenseCategory::query()
            ->whereIn('id', $ids)
            ->orderByDesc('depth')
            ->get()
            ->map(fn (ExpenseCategory $each) => $this->check($each, $on))
            ->filter(fn (LimitReport $report) => $report->needsAttention())
            ->values();
    }

    /**
     * The window a limit is measured over.
     *
     * The week runs Saturday to Friday, and the year follows the configured
     * fiscal year rather than always January.
     *
     * @return array{Carbon, Carbon}
     */
    public function periodRange(LimitPeriod $period, DateTimeInterface|string|null $on = null): array
    {
        $on = $this->day($on);

        return match ($period) {
            LimitPeriod::Daily => [$on->copy()->startOfDay(), $on->copy()->endOfDay()],
            LimitPeriod::Weekly => [
                $on->copy()->startOfWeek(Carbon::SATURDAY),
                $on->copy()->startOfWeek(Carbon::SATURDAY)->addDays(6),
            ],
            LimitPeriod::Monthly => [$on->copy()->startOfMonth(), $on->copy()->endOfMonth()],
            LimitPeriod::Yearly => $this->fiscalYear($on),
        };
    }

    /**
     * Refuse a limit override that cannot be stored sensibly.
     *
     * This is the one thing in the limit system that throws, and it is
     * about configuration, never about spending.
     *
     * @throws LimitException
     */
    public function ensureOverrideFits(
        ExpenseCategory $category,
        DateTimeInterface|string $start,
        DateTimeInterface|string $end,
        ?float $min = null,
        ?float $max = null,
        ?int $ignoreId = null,
    ): void {
        $start = $this->day($start);
        $end = $this->day($end);

        if ($end->lt($start)) {
            throw LimitException::backwardsPeriod();
        }

        if ($min !== null && $max !== null && Money::greaterThan($min, $max)) {
            throw LimitException::minAboveMax();
        }

        $clashes = CategoryLimitOverride::query()
            ->where('expense_category_id', $category->getKey())
            ->overlapping($start, $end)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($clashes) {
            throw LimitException::overlappingOverride();
        }
    }

    private function report(
        ExpenseCategory $category,
        string $spent,
        ?CategoryLimitOverride $override,
        Carbon $start,
        Carbon $end,
    ): LimitReport {
        // An override replaces the figures it supplies and leaves the rest
        // of the category's own limits standing.
        $min = $override?->min_limit ?? $category->min_limit;
        $max = $override?->max_limit ?? $category->max_limit;

        $min = $min === null ? null : Money::of($min);
        $max = $max === null ? null : Money::of($max);

        $percentUsed = $max === null ? 0.0 : Money::percentOf($spent, $max);
        $isOver = $max !== null && Money::greaterThan($spent, $max);
        $isShort = $min !== null && Money::compare($spent, $min) < 0;

        return new LimitReport(
            categoryId: $category->getKey(),
            status: $this->statusFor($isOver, $isShort, $max, $percentUsed),
            period: $category->limit_period,
            periodStart: $start,
            periodEnd: $end,
            spent: $spent,
            min: $min,
            max: $max,
            remaining: $max === null ? null : Money::max(Money::ZERO, Money::subtract($max, $spent)),
            overAmount: $isOver ? Money::subtract($spent, $max) : Money::ZERO,
            shortfall: $isShort ? Money::subtract($min, $spent) : Money::ZERO,
            percentUsed: $percentUsed,
            includesChildren: $category->limit_includes_children,
            fromOverride: $override !== null,
        );
    }

    private function statusFor(bool $isOver, bool $isShort, ?string $max, float $percentUsed): LimitStatus
    {
        if ($isOver) {
            return LimitStatus::Exceeded;
        }

        if ($max !== null && $percentUsed >= $this->warnThreshold()) {
            return LimitStatus::NearMax;
        }

        if ($isShort) {
            return LimitStatus::UnderMin;
        }

        return LimitStatus::Normal;
    }

    private function warnThreshold(): float
    {
        return (float) setting('warn_threshold_percent', 80);
    }

    /**
     * @return array{Carbon, Carbon}
     */
    private function fiscalYear(Carbon $on): array
    {
        $startMonth = (int) setting('fiscal_year_start_month', 1);
        $startMonth = max(1, min(12, $startMonth));

        $start = $on->copy()->startOfMonth()->setMonth($startMonth);

        if ($on->month < $startMonth) {
            $start->subYear();
        }

        return [$start, $start->copy()->addYear()->subDay()->endOfDay()];
    }

    private function day(DateTimeInterface|string|null $on): Carbon
    {
        return $on === null ? today() : Carbon::parse($on)->startOfDay();
    }
}
