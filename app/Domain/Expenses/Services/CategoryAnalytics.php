<?php

namespace App\Domain\Expenses\Services;

use App\Domain\Expenses\DTOs\BeneficiaryTotal;
use App\Domain\Expenses\DTOs\CategoryBand;
use App\Domain\Expenses\DTOs\CategoryLimitRow;
use App\Domain\Expenses\DTOs\CategoryMovement;
use App\Domain\Expenses\DTOs\CategoryStack;
use App\Domain\Expenses\DTOs\CategoryTotal;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\LimitDigest;
use App\Domain\Expenses\DTOs\LimitReport;
use App\Domain\Expenses\DTOs\MoversDigest;
use App\Domain\Expenses\DTOs\Series;
use App\Domain\Expenses\DTOs\SeriesPoint;
use App\Domain\Expenses\Enums\LimitStatus;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Support\AnalyticsCache;
use App\Support\Memo;
use App\Support\Money;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * The figures that are about categories rather than about time: who spent
 * the most, who moved, who is over their limit, and who the money went to.
 *
 * Reached through AnalyticsService::categories(), and caches through it,
 * so these answers are retired by the same generation as the rest.
 */
class CategoryAnalytics
{
    /**
     * Bands on a stacked chart before the rest of the level is gathered
     * behind them — the five the specification names.
     */
    public const BANDS = 5;

    public function __construct(
        private readonly ExpenseCalculator $calculator,
        private readonly LimitChecker $limits,
        private readonly AnalyticsService $analytics,
    ) {}

    /**
     * Every category with what it spent, biggest first.
     *
     * Totals include everything beneath a category unless own totals are
     * asked for, and the share is of the whole company's spending.
     *
     * @return Collection<int, CategoryTotal>
     */
    public function totals(DateRange $range, bool $rollup = true, ?int $depth = null): Collection
    {
        $key = 'categories.totals.'.$range->key().'.'.($rollup ? 'rollup' : 'own').'.'.($depth ?? 'any');

        return $this->analytics->remember($key, function () use ($range, $rollup, $depth) {
            $categories = $this->categories();
            $companyTotal = $this->analytics->sum($range);

            $values = $rollup
                ? $this->calculator->rollupMany($range->start, $range->end)
                : $this->calculator->ownMany($range->start, $range->end);

            $counts = $this->counts($range, $categories, $rollup);

            return $categories
                ->when($depth !== null, fn (Collection $all) => $all->where('depth', $depth))
                ->map(fn (ExpenseCategory $category) => new CategoryTotal(
                    categoryId: $category->getKey(),
                    name: $category->name,
                    slug: $category->slug,
                    color: $category->color,
                    icon: $category->icon,
                    depth: $category->depth,
                    parentId: $category->parent_id,
                    value: $values[$category->getKey()] ?? Money::ZERO,
                    share: Money::percentOf($values[$category->getKey()] ?? Money::ZERO, $companyTotal),
                    count: $counts[$category->getKey()] ?? 0,
                ))
                ->sortByDesc(fn (CategoryTotal $total) => (float) $total->value)
                ->values();
        });
    }

    /**
     * The categories that took the most, top level by default — a list
     * mixing parents with their own children would count the same money
     * twice.
     *
     * @return Collection<int, CategoryTotal>
     */
    public function top(DateRange $range, int $limit = 5, ?int $depth = 0): Collection
    {
        return $this->totals($range, depth: $depth)
            ->filter(fn (CategoryTotal $total) => Money::isPositive($total->value))
            ->take($limit)
            ->values();
    }

    /**
     * The categories that took the least, leaving out the ones that took
     * nothing at all — a list of zeros says nothing.
     *
     * @return Collection<int, CategoryTotal>
     */
    public function bottom(DateRange $range, int $limit = 5, ?int $depth = 0): Collection
    {
        return $this->totals($range, depth: $depth)
            ->filter(fn (CategoryTotal $total) => Money::isPositive($total->value))
            ->reverse()
            ->take($limit)
            ->values();
    }

    /**
     * Top-level categories with their share of the whole, so the slices
     * add up to a hundred.
     *
     * @return Collection<int, CategoryTotal>
     */
    public function distribution(DateRange $range): Collection
    {
        return $this->totals($range, depth: 0)
            ->filter(fn (CategoryTotal $total) => Money::isPositive($total->value))
            ->values();
    }

    /**
     * The categories that moved most against the period before.
     */
    public function movers(DateRange $range, int $limit = 5): MoversDigest
    {
        $previous = $range->previous();

        if ($previous === null) {
            return new MoversDigest(collect(), collect());
        }

        $key = 'categories.movers.'.$range->key().'.'.$limit;

        return $this->analytics->remember($key, function () use ($range, $previous, $limit) {
            $current = $this->calculator->rollupMany($range->start, $range->end);
            $before = $this->calculator->rollupMany($previous->start, $previous->end);

            $movements = $this->categories()
                ->where('depth', 0)
                ->map(fn (ExpenseCategory $category) => CategoryMovement::between(
                    categoryId: $category->getKey(),
                    name: $category->name,
                    color: $category->color,
                    current: $current[$category->getKey()] ?? Money::ZERO,
                    previous: $before[$category->getKey()] ?? Money::ZERO,
                ))
                ->reject(fn (CategoryMovement $movement) => $movement->direction === 'flat')
                ->sortByDesc(fn (CategoryMovement $movement) => (float) $movement->magnitude());

            return new MoversDigest(
                up: $movements->where('direction', 'up')->take($limit)->values(),
                down: $movements->where('direction', 'down')->take($limit)->values(),
            );
        });
    }

    /**
     * Categories past their maximum, with the total overspend.
     */
    public function overLimit(DateTimeInterface|string|null $on = null): LimitDigest
    {
        return $this->digest(LimitStatus::Exceeded, $on, fn ($report) => $report->overAmount);
    }

    /**
     * Categories closing in on their maximum.
     */
    public function nearLimit(DateTimeInterface|string|null $on = null): LimitDigest
    {
        return $this->digest(LimitStatus::NearMax, $on, fn ($report) => $report->remaining ?? Money::ZERO);
    }

    /**
     * Categories that have not reached their minimum, with the total
     * shortfall. Informational: spending less than planned is not a fault.
     */
    public function underMinimum(DateTimeInterface|string|null $on = null): LimitDigest
    {
        return $this->digest(LimitStatus::UnderMin, $on, fn ($report) => $report->shortfall);
    }

    /**
     * All three limit states from one reading.
     *
     * The three digests above each ask the checker where every category
     * stands, and the screens that show the warnings — the banner above a
     * table, the limits page — want all three at once. Asking separately
     * would read the same spending three times, so this asks once and
     * splits the answer.
     *
     * @return array{exceeded: LimitDigest, near_max: LimitDigest, under_min: LimitDigest}
     */
    public function limitStates(DateTimeInterface|string|null $on = null): array
    {
        $reports = $this->limits->checkAll($on);

        return [
            'exceeded' => $this->digest(
                LimitStatus::Exceeded, $on, fn ($report) => $report->overAmount, $reports,
            ),
            'near_max' => $this->digest(
                LimitStatus::NearMax, $on, fn ($report) => $report->remaining ?? Money::ZERO, $reports,
            ),
            'under_min' => $this->digest(
                LimitStatus::UnderMin, $on, fn ($report) => $report->shortfall, $reports,
            ),
        ];
    }

    /**
     * The same monthly series for several categories, sharing one x-axis.
     *
     * @param  iterable<ExpenseCategory>  $categories
     * @return Collection<int, Series>
     */
    public function compare(iterable $categories, DateRange $range): Collection
    {
        return collect($categories)->mapWithKeys(fn (ExpenseCategory $category) => [
            $category->getKey() => $this->analytics->monthlySeries($range, $category),
        ]);
    }

    /**
     * A category split into its children over time — Advances by person.
     *
     * Spending filed directly on the parent gets its own series under the
     * parent's own id, so the stack still adds up to the parent's total.
     *
     * @return Collection<int, Series>
     */
    public function breakdown(ExpenseCategory $category, DateRange $range): Collection
    {
        $series = $this->compare($category->children()->ordered()->get(), $range);

        $own = $this->analytics->monthlySeries($range, $category, rollup: false);

        if (Money::isPositive($own->total)) {
            $series = $series->prepend($own, $category->getKey());
        }

        return $series;
    }

    /**
     * One level of the tree as a stack: a band per category, month by
     * month, biggest band first.
     *
     * Without a parent the level is the top one, which is the chart the
     * dashboard opens on. With a parent it is that category's children —
     * Advances split into Ahmed, Hossam and the rest — and the money filed
     * on the parent itself becomes a band of its own, so the columns still
     * add up to what the parent spent rather than to what its children did.
     *
     * The level's tail is gathered into one band the way the ring gathers
     * its own (D-041): five bands and "everything else" is a reading, and
     * twenty bands in five repeating colours is not.
     *
     * The whole thing is three queries whatever the level or the span: the
     * categories at this level, and the two rollupByMonth() makes.
     */
    public function stack(
        DateRange $range,
        ?ExpenseCategory $parent = null,
        int $limit = self::BANDS,
    ): CategoryStack {
        // A stack is drawn over named months, and "all time" names none.
        // Its callers anchor a window on the chosen period instead.
        if ($range->isUnbounded()) {
            return CategoryStack::of([], []);
        }

        $key = 'categories.stack.'.$range->key().'.'.($parent?->getKey() ?? 'roots').'.'.$limit;

        return $this->analytics->remember($key, function () use ($range, $parent, $limit) {
            $months = $this->months($range);
            $monthly = $this->calculator->rollupByMonth($range->start, $range->end);

            $children = $parent === null
                ? ExpenseCategory::query()->roots()->ordered()->get()
                : $parent->children()->ordered()->get();

            // Ranked over the whole window rather than over its last
            // column: the order of the bands is the order the legend is
            // read in, and it should not change as a month goes by.
            $ranked = $children
                ->map(fn (ExpenseCategory $category) => [
                    'category' => $category,
                    'series' => $this->band($monthly, $months, [$category->getKey()]),
                ])
                ->filter(fn (array $row) => Money::isPositive($row['series']->total))
                ->sortByDesc(fn (array $row) => (float) $row['series']->total)
                ->values();

            $bands = $ranked
                ->take($limit)
                ->map(fn (array $row) => new CategoryBand(
                    categoryId: $row['category']->getKey(),
                    name: $row['category']->name,
                    series: $row['series'],
                ))
                ->all();

            $rest = $ranked->slice($limit);

            if ($rest->isNotEmpty()) {
                $bands[] = new CategoryBand(
                    categoryId: null,
                    name: __('dashboard.charts.other'),
                    series: $this->band(
                        $monthly,
                        $months,
                        $rest->map(fn (array $row) => $row['category']->getKey())->all(),
                    ),
                );
            }

            if ($parent !== null) {
                $own = $this->ownBand($monthly, $months, $parent, $children);

                if (Money::isPositive($own->total)) {
                    $bands[] = new CategoryBand(
                        categoryId: null,
                        name: __('dashboard.charts.direct'),
                        series: $own,
                    );
                }
            }

            return CategoryStack::of(array_column($months, 'label'), $bands);
        });
    }

    /**
     * Who the money went to, most first.
     *
     * @return Collection<int, BeneficiaryTotal>
     */
    public function beneficiaries(DateRange $range, int $limit = 10): Collection
    {
        $key = 'categories.beneficiaries.'.$range->key().'.'.$limit;

        return $this->analytics->remember($key, function () use ($range, $limit) {
            $query = Expense::query()->approved()
                ->whereNotNull('beneficiary')
                ->where('beneficiary', '!=', '')
                ->selectRaw('beneficiary, SUM(amount) as total, COUNT(*) as payments, MAX(spent_at) as last_spent_at')
                ->groupBy('beneficiary')
                ->orderByDesc('total')
                ->limit($limit);

            if (! $range->isUnbounded()) {
                $query->between($range->start, $range->end);
            }

            $rows = $query->get();
            $total = Money::sum($rows->pluck('total'));

            return $rows->map(fn ($row) => new BeneficiaryTotal(
                name: $row->beneficiary,
                value: Money::of($row->total),
                count: (int) $row->payments,
                lastSpentAt: $row->last_spent_at,
                share: Money::percentOf($row->total, $total),
            ))->values();
        });
    }

    /**
     * @param  Closure(LimitReport): string  $amount
     * @param  Collection<int, LimitReport>|null  $reports  a reading already in hand
     */
    private function digest(
        LimitStatus $status,
        DateTimeInterface|string|null $on,
        callable $amount,
        ?Collection $reports = null,
    ): LimitDigest {
        $categories = $this->categories()->keyBy(fn (ExpenseCategory $category) => $category->getKey());

        $rows = ($reports ?? $this->limits->checkAll($on))
            ->filter(fn ($report) => $report->status === $status)
            ->map(function ($report) use ($categories) {
                $category = $categories->get($report->categoryId);

                return new CategoryLimitRow(
                    categoryId: $report->categoryId,
                    name: $category?->name ?? '',
                    slug: $category?->slug ?? '',
                    color: $category?->color,
                    icon: $category?->icon,
                    report: $report,
                );
            })
            ->sortByDesc(fn (CategoryLimitRow $row) => (float) $amount($row->report))
            ->values();

        return new LimitDigest(
            rows: $rows,
            total: Money::sum($rows->map(fn (CategoryLimitRow $row) => $amount($row->report))),
        );
    }

    /**
     * The columns of a stack: every month the window touches, in order.
     *
     * @return list<array{key: string, label: string}>
     */
    private function months(DateRange $range): array
    {
        $months = [];

        for ($month = $range->start->copy()->startOfMonth(); $month->lte($range->end); $month->addMonthNoOverflow()) {
            $months[] = [
                'key' => $month->format('Y-m'),
                'label' => $month->translatedFormat('M Y'),
            ];
        }

        return $months;
    }

    /**
     * One band: what these categories spent together, month by month.
     *
     * Several ids only ever means siblings — the gathered tail of a level —
     * so their rollups are added rather than counted twice.
     *
     * @param  array<string, array<int, string>>  $monthly
     * @param  list<array{key: string, label: string}>  $months
     * @param  list<int>  $ids
     */
    private function band(array $monthly, array $months, array $ids): Series
    {
        return Series::of(array_map(
            fn (array $month) => new SeriesPoint(
                key: $month['key'],
                label: $month['label'],
                value: Money::sum(array_map(
                    fn (int $id) => $monthly[$month['key']][$id] ?? Money::ZERO,
                    $ids,
                )),
            ),
            $months,
        ));
    }

    /**
     * What is filed on a category itself rather than on any of its
     * children: its rollup less its children's.
     *
     * Read this way rather than with a query of its own, because it has to
     * be the same arithmetic the rest of the stack is made of — anything
     * else and the bands would stop adding up to the parent's total.
     *
     * @param  array<string, array<int, string>>  $monthly
     * @param  list<array{key: string, label: string}>  $months
     * @param  Collection<int, ExpenseCategory>  $children
     */
    private function ownBand(array $monthly, array $months, ExpenseCategory $parent, Collection $children): Series
    {
        $rollup = $this->band($monthly, $months, [$parent->getKey()]);
        $beneath = $this->band(
            $monthly,
            $months,
            $children->map(fn (ExpenseCategory $child) => $child->getKey())->all(),
        );

        return Series::of(array_map(
            fn (SeriesPoint $point, SeriesPoint $under) => new SeriesPoint(
                key: $point->key,
                label: $point->label,
                value: Money::subtract($point->value, $under->value),
            ),
            $rollup->points,
            $beneath->points,
        ));
    }

    /**
     * Counts per category, folded up the tree the same way the totals are.
     *
     * @param  Collection<int, ExpenseCategory>  $categories
     * @return array<int, int>
     */
    private function counts(DateRange $range, Collection $categories, bool $rollup): array
    {
        $query = Expense::query()->approved()
            ->selectRaw('expense_category_id, COUNT(*) as payments')
            ->groupBy('expense_category_id');

        if (! $range->isUnbounded()) {
            $query->between($range->start, $range->end);
        }

        $own = $query->pluck('payments', 'expense_category_id');

        $counts = $categories->mapWithKeys(fn (ExpenseCategory $category) => [
            $category->getKey() => (int) $own->get($category->getKey(), 0),
        ])->all();

        if (! $rollup) {
            return $counts;
        }

        foreach ($categories as $category) {
            $payments = (int) $own->get($category->getKey(), 0);

            if ($payments === 0) {
                continue;
            }

            foreach ($category->ancestorIds() as $ancestorId) {
                if (array_key_exists($ancestorId, $counts)) {
                    $counts[$ancestorId] += $payments;
                }
            }
        }

        return $counts;
    }

    /**
     * @return Collection<int, ExpenseCategory>
     */
    private function categories(): Collection
    {
        // Read once per request: nine of the answers in this class walk
        // the same ordered list of categories to build different rows out
        // of it (D-070).
        return Memo::once(
            AnalyticsCache::key('categories.ordered'),
            fn () => ExpenseCategory::query()->ordered()->get(),
        );
    }
}
