<?php

namespace App\Domain\Expenses\Services;

use App\Domain\Expenses\DTOs\Breakdown;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\HeatmapDay;
use App\Domain\Expenses\DTOs\PeakDay;
use App\Domain\Expenses\DTOs\Series;
use App\Domain\Expenses\DTOs\SeriesPoint;
use App\Domain\Expenses\DTOs\SubscriptionRow;
use App\Domain\Expenses\DTOs\SubscriptionsDigest;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Enums\PaymentMethod;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The shape of the spending rather than its size: which day of the week
 * the money goes, which day of the year was the heaviest, how the month
 * builds up, and what is being paid for over and over.
 *
 * Reached through AnalyticsService::patterns().
 */
class PatternAnalytics
{
    public function __construct(
        private readonly ExpenseCalculator $calculator,
        private readonly AnalyticsService $analytics,
    ) {}

    /**
     * The heaviest single day in the period.
     */
    public function peakDay(DateRange $range): PeakDay
    {
        return $this->analytics->remember('patterns.peak.'.$range->key(), function () use ($range) {
            $days = $this->dailyRows($range);

            if ($days === []) {
                return PeakDay::none();
            }

            $peak = collect($days)->sortByDesc(fn (array $day) => (float) $day['value'])->keys()->first();

            return new PeakDay(
                date: $peak,
                value: $days[$peak]['value'],
                count: $days[$peak]['count'],
            );
        });
    }

    /**
     * Which days of the week the money tends to go out on.
     *
     * Grouped in PHP from the daily totals rather than in SQL: MySQL and
     * SQLite spell weekday extraction differently, and a year of days is
     * a few hundred rows.
     */
    public function weekdays(DateRange $range): Breakdown
    {
        return $this->analytics->remember('patterns.weekdays.'.$range->key(), function () use ($range) {
            $rows = [];

            // Saturday first, the way the week is read here.
            for ($index = 0; $index < 7; $index++) {
                $day = Carbon::today()->startOfWeek(Carbon::SATURDAY)->addDays($index);

                $rows[(string) $index] = [
                    'label' => $day->translatedFormat('l'),
                    'value' => Money::ZERO,
                    'count' => 0,
                ];
            }

            foreach ($this->dailyRows($range) as $date => $day) {
                $index = (string) $this->weekdayIndex(Carbon::parse($date));

                $rows[$index]['value'] = Money::add($rows[$index]['value'], $day['value']);
                $rows[$index]['count'] += $day['count'];
            }

            return Breakdown::of($rows);
        });
    }

    /**
     * A square per day for a calendar heatmap, quiet days included.
     *
     * @return Collection<int, HeatmapDay>
     */
    public function heatmap(?DateRange $range = null): Collection
    {
        $range ??= DatePreset::Last12Months->range();

        return $this->analytics->remember('patterns.heatmap.'.$range->key(), function () use ($range) {
            $days = $this->dailyRows($range);
            $busiest = collect($days)->map(fn (array $day) => (float) $day['value'])->max() ?: 0.0;

            $squares = collect();

            for ($day = $range->start->copy(); $day->lte($range->end); $day->addDay()) {
                $date = $day->toDateString();
                $value = $days[$date]['value'] ?? Money::ZERO;

                $squares->push(new HeatmapDay(
                    date: $date,
                    value: $value,
                    count: $days[$date]['count'] ?? 0,
                    intensity: $busiest > 0 ? round((float) $value / $busiest, 4) : 0.0,
                    weekday: $this->weekdayIndex($day),
                ));
            }

            return $squares;
        });
    }

    /**
     * Spending built up day by day through the period.
     */
    public function cumulative(DateRange $range): Series
    {
        return $this->analytics->remember('patterns.cumulative.'.$range->key(), function () use ($range) {
            $days = $this->dailyRows($range);
            $running = Money::ZERO;
            $points = [];

            for ($day = $range->start->copy(); $day->lte($range->end); $day->addDay()) {
                $date = $day->toDateString();
                $running = Money::add($running, $days[$date]['value'] ?? Money::ZERO);

                $points[] = new SeriesPoint(
                    key: $date,
                    label: $day->translatedFormat('j M'),
                    value: $running,
                );
            }

            return Series::of($points);
        });
    }

    /**
     * This month's build-up against last month's, day of month by day of
     * month — the pair a "are we ahead of last month" chart needs.
     *
     * @return array{current: Series, previous: Series}
     */
    public function cumulativeComparison(?DateRange $range = null): array
    {
        $range ??= DatePreset::ThisMonth->range();
        $previous = $range->previous();

        return [
            'current' => $this->cumulative($range),
            'previous' => $previous === null ? Series::of([]) : $this->cumulative($previous),
        ];
    }

    /**
     * A short monthly run per category, for the sparkline on its row.
     *
     * One grouped query for every category at once, folded up the tree
     * the same way the totals are.
     *
     * @return Collection<int, Series>
     */
    public function trends(int $months = 6, ?int $depth = null): Collection
    {
        $range = DateRange::custom(
            today()->copy()->subMonthsNoOverflow($months - 1)->startOfMonth(),
            today()->endOfMonth(),
        );

        return $this->analytics->remember('patterns.trends.'.$range->key().'.'.($depth ?? 'any'), function () use ($range, $depth) {
            $categories = ExpenseCategory::query()->get(['id', 'parent_id', 'path', 'depth']);
            $monthKeys = $this->monthKeys($range);

            $grid = $this->monthlyGrid($range, $categories, $monthKeys);

            return $categories
                ->when($depth !== null, fn (Collection $all) => $all->where('depth', $depth))
                ->mapWithKeys(fn (ExpenseCategory $category) => [
                    $category->getKey() => Series::of(array_map(
                        fn (string $month) => new SeriesPoint(
                            key: $month,
                            label: Carbon::parse($month.'-01')->translatedFormat('M'),
                            value: $grid[$category->getKey()][$month] ?? Money::ZERO,
                        ),
                        $monthKeys,
                    )),
                ]);
        });
    }

    /**
     * How the money was paid.
     */
    public function paymentMethods(DateRange $range): Breakdown
    {
        return $this->analytics->remember('patterns.payment_methods.'.$range->key(), function () use ($range) {
            $totals = $this->groupedTotals($range, 'payment_method');

            $rows = [];

            foreach (PaymentMethod::cases() as $method) {
                $row = $totals->get($method->value);

                if ($row === null) {
                    continue;
                }

                $rows[$method->value] = [
                    'label' => $method->label(),
                    'value' => Money::of($row->total),
                    'count' => (int) $row->payments,
                ];
            }

            // Expenses recorded without a method still have to add up.
            $unspecified = $totals->get('');

            if ($unspecified !== null) {
                $rows['unspecified'] = [
                    'label' => __('enums.payment_method.other'),
                    'value' => Money::of($unspecified->total),
                    'count' => (int) $unspecified->payments,
                ];
            }

            return Breakdown::of($rows);
        });
    }

    /**
     * How the spending splits across the kinds of category: fixed costs,
     * variable ones, subscriptions and advances.
     */
    public function categoryTypes(DateRange $range): Breakdown
    {
        return $this->analytics->remember('patterns.category_types.'.$range->key(), function () use ($range) {
            $query = Expense::query()
                ->join('expense_categories', 'expenses.expense_category_id', '=', 'expense_categories.id')
                ->selectRaw('expense_categories.type as type, SUM(expenses.amount) as total, COUNT(*) as payments')
                ->groupBy('expense_categories.type');

            if (! $range->isUnbounded()) {
                $query->between($range->start, $range->end);
            }

            $totals = $query->get()->keyBy('type');

            $rows = [];

            foreach (ExpenseType::cases() as $type) {
                $row = $totals->get($type->value);

                if ($row === null) {
                    continue;
                }

                $rows[$type->value] = [
                    'label' => $type->label(),
                    'value' => Money::of($row->total),
                    'count' => (int) $row->payments,
                ];
            }

            return Breakdown::of($rows);
        });
    }

    /**
     * What the company pays for every month, and the yearly bill that
     * implies at the rate it has been running.
     */
    public function subscriptions(int $months = 6): SubscriptionsDigest
    {
        $range = DateRange::custom(
            today()->copy()->subMonthsNoOverflow($months - 1)->startOfMonth(),
            today()->endOfMonth(),
        );

        return $this->analytics->remember('patterns.subscriptions.'.$range->key(), function () use ($range, $months) {
            $categories = ExpenseCategory::query()
                ->where('type', ExpenseType::Subscription)
                ->ordered()
                ->get();

            if ($categories->isEmpty()) {
                return new SubscriptionsDigest(
                    rows: collect(),
                    monthlyTotal: Money::ZERO,
                    projectedAnnual: Money::ZERO,
                );
            }

            $ids = $categories->map(fn (ExpenseCategory $category) => $category->getKey())->all();

            /*
             * Three queries for the whole card rather than four per row.
             *
             * Written out as a loop this read what it was: for each
             * subscription, does it have children, what did it spend,
             * how many payments were there, and when was the last one --
             * four questions per category, each one its own query. Twelve
             * subscriptions was forty-nine queries, and the figure that
             * came back was the same one the database can produce for
             * every category in a single grouped pass (D-070).
             */
            $parents = ExpenseCategory::query()
                ->whereIn('parent_id', $ids)
                ->distinct()
                ->pluck('parent_id')
                ->all();

            $totals = Expense::query()
                ->whereIn('expense_category_id', $ids)
                ->between($range->start, $range->end)
                ->selectRaw('expense_category_id, SUM(amount) as total, COUNT(*) as payments, MAX(spent_at) as last_spent_at')
                ->groupBy('expense_category_id')
                ->get()
                ->keyBy('expense_category_id');

            $rows = collect();

            foreach ($categories as $category) {
                // Only the leaves actually carry the payments; a parent
                // would double what its children already report.
                if (in_array($category->getKey(), $parents, true)) {
                    continue;
                }

                $row = $totals->get($category->getKey());
                $total = Money::of($row->total ?? 0);

                if (! Money::isPositive($total)) {
                    continue;
                }

                $monthly = Money::divide($total, $months);

                $rows->push(new SubscriptionRow(
                    categoryId: $category->getKey(),
                    name: $category->name,
                    color: $category->color,
                    monthlyAverage: $monthly,
                    projectedAnnual: Money::multiply($monthly, 12),
                    payments: (int) $row->payments,
                    lastPaidAt: $row->last_spent_at,
                ));
            }

            $rows = $rows->sortByDesc(fn (SubscriptionRow $row) => (float) $row->monthlyAverage)->values();
            $monthlyTotal = Money::sum($rows->map(fn (SubscriptionRow $row) => $row->monthlyAverage));

            return new SubscriptionsDigest(
                rows: $rows,
                monthlyTotal: $monthlyTotal,
                projectedAnnual: Money::multiply($monthlyTotal, 12),
            );
        });
    }

    /**
     * Totals and payment counts per day, from one grouped query.
     *
     * @return array<string, array{value: string, count: int}>
     */
    private function dailyRows(DateRange $range): array
    {
        // Aliased to "day" on purpose: read as spent_at it would come back
        // through the model's date accessor as a Carbon, which cannot key
        // an array.
        $query = Expense::query()
            ->selectRaw('spent_at as day, SUM(amount) as total, COUNT(*) as payments')
            ->groupBy('spent_at');

        if (! $range->isUnbounded()) {
            $query->between($range->start, $range->end);
        }

        return $query->get()
            ->mapWithKeys(fn ($row) => [
                $row->day => ['value' => Money::of($row->total), 'count' => (int) $row->payments],
            ])
            ->all();
    }

    /**
     * @return Collection<string, object>
     */
    private function groupedTotals(DateRange $range, string $column): Collection
    {
        $query = Expense::query()
            ->selectRaw("COALESCE($column, '') as bucket, SUM(amount) as total, COUNT(*) as payments")
            ->groupByRaw("COALESCE($column, '')");

        if (! $range->isUnbounded()) {
            $query->between($range->start, $range->end);
        }

        return $query->get()->keyBy('bucket');
    }

    /**
     * Spending per category per month, folded up the tree.
     *
     * @param  Collection<int, ExpenseCategory>  $categories
     * @param  list<string>  $monthKeys
     * @return array<int, array<string, string>>
     */
    private function monthlyGrid(DateRange $range, Collection $categories, array $monthKeys): array
    {
        $rows = Expense::query()
            ->between($range->start, $range->end)
            ->selectRaw('expense_category_id, substr(spent_at, 1, 7) as month, SUM(amount) as total')
            ->groupByRaw('expense_category_id, substr(spent_at, 1, 7)')
            ->get();

        $grid = [];

        foreach ($categories as $category) {
            $grid[$category->getKey()] = array_fill_keys($monthKeys, Money::ZERO);
        }

        $byId = $categories->keyBy(fn (ExpenseCategory $category) => $category->getKey());

        foreach ($rows as $row) {
            $amount = Money::of($row->total);
            $category = $byId->get($row->expense_category_id);

            if ($category === null) {
                continue;
            }

            foreach ([$category->getKey(), ...$category->ancestorIds()] as $id) {
                if (isset($grid[$id][$row->month])) {
                    $grid[$id][$row->month] = Money::add($grid[$id][$row->month], $amount);
                }
            }
        }

        return $grid;
    }

    /**
     * @return list<string>
     */
    private function monthKeys(DateRange $range): array
    {
        $keys = [];

        for ($month = $range->start->copy()->startOfMonth(); $month->lte($range->end); $month->addMonthNoOverflow()) {
            $keys[] = $month->format('Y-m');
        }

        return $keys;
    }

    /**
     * 0 for Saturday through 6 for Friday.
     */
    private function weekdayIndex(Carbon $day): int
    {
        return ($day->dayOfWeek + 1) % 7;
    }
}
