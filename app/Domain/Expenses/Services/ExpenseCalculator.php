<?php

namespace App\Domain\Expenses\Services;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Support\AnalyticsCache;
use App\Support\Memo;
use App\Support\Money;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What a category spent.
 *
 * Two readings of the same question: own() is the money filed directly
 * against a category, rollup() adds everything filed against its
 * descendants. The dashboard shows rollups — "Advances" means Ahmed plus
 * Hossam plus everyone else — while own() is what the category itself
 * carries.
 *
 * Totals are summed by the database and carried as exact decimal strings;
 * soft-deleted expenses never count.
 */
class ExpenseCalculator
{
    /**
     * Money filed directly against this category.
     */
    public function own(
        ExpenseCategory|int $category,
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $to = null,
    ): string {
        return Money::of(
            $this->query($from, $to)->forCategory($category)->sum('amount')
        );
    }

    /**
     * Money filed against this category or anything beneath it.
     */
    public function rollup(
        ExpenseCategory|int $category,
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $to = null,
    ): string {
        return Money::of(
            $this->query($from, $to)->forCategoryTree($category)->sum('amount')
        );
    }

    /**
     * Everything the company spent in the period.
     */
    public function total(
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $to = null,
    ): string {
        return Money::of($this->query($from, $to)->sum('amount'));
    }

    public function count(
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $to = null,
    ): int {
        return $this->query($from, $to)->count();
    }

    /**
     * Direct totals for every category, keyed by id.
     *
     * One grouped query for the whole tree, so a screen listing categories
     * never asks per row.
     *
     * @return array<int, string>
     */
    public function ownMany(
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $to = null,
    ): array {
        return $this->ownTotals($this->categories(), $from, $to);
    }

    /**
     * Rollup totals for every category, keyed by id.
     *
     * The database sums each category once; the tree is then folded in PHP
     * by walking each category's recorded ancestors. Two queries for the
     * whole tree instead of one per branch, and the addition stays exact
     * because it is done on decimal strings.
     *
     * @return array<int, string>
     */
    public function rollupMany(
        DateTimeInterface|string|null $from = null,
        DateTimeInterface|string|null $to = null,
    ): array {
        $categories = $this->categories();
        $own = $this->ownTotals($categories, $from, $to);
        $rollup = $own;

        foreach ($categories as $category) {
            $amount = $own[$category->getKey()] ?? Money::ZERO;

            if (Money::isZero($amount)) {
                continue;
            }

            foreach ($category->ancestorIds() as $ancestorId) {
                if (array_key_exists($ancestorId, $rollup)) {
                    $rollup[$ancestorId] = Money::add($rollup[$ancestorId], $amount);
                }
            }
        }

        return $rollup;
    }

    /**
     * Rollup totals for every category in every month of the period, keyed
     * by month and then by category id.
     *
     * The shape a stacked chart reads from, and the reason it costs the
     * same at twelve months as at one: the database groups by month and by
     * category in a single pass, and the tree is folded afterwards in PHP
     * exactly as rollupMany() folds it — so six bands over six months are
     * two queries rather than thirty-six.
     *
     * @return array<string, array<int, string>>
     */
    public function rollupByMonth(
        DateTimeInterface|string $from,
        DateTimeInterface|string $to,
    ): array {
        $ancestors = $this->categories()
            ->mapWithKeys(fn (ExpenseCategory $category) => [
                $category->getKey() => $category->ancestorIds(),
            ])
            ->all();

        $rows = $this->query($from, $to)
            ->selectRaw('substr(spent_at, 1, 7) as month, expense_category_id, SUM(amount) as total')
            ->groupByRaw('substr(spent_at, 1, 7), expense_category_id')
            ->get();

        $months = [];

        foreach ($rows as $row) {
            $categoryId = (int) $row->expense_category_id;
            $amount = Money::of($row->total);

            // A category that is no longer in the tree is in no rollup
            // either — the same rule rollupMany() keeps.
            if (! array_key_exists($categoryId, $ancestors) || Money::isZero($amount)) {
                continue;
            }

            foreach ([$categoryId, ...$ancestors[$categoryId]] as $target) {
                $months[$row->month][$target] = Money::add(
                    $months[$row->month][$target] ?? Money::ZERO,
                    $amount,
                );
            }
        }

        return $months;
    }

    /**
     * Totals per day in the period, keyed by date — the shape a line or a
     * heatmap reads from.
     *
     * @return array<string, string>
     */
    public function dailyTotals(
        DateTimeInterface|string $from,
        DateTimeInterface|string $to,
        ExpenseCategory|int|null $category = null,
        bool $rollup = true,
    ): array {
        $query = $this->query($from, $to)
            ->selectRaw('spent_at, SUM(amount) as total')
            ->groupBy('spent_at')
            ->orderBy('spent_at');

        if ($category !== null) {
            $rollup ? $query->forCategoryTree($category) : $query->forCategory($category);
        }

        return $query->pluck('total', 'spent_at')
            ->map(fn ($total) => Money::of($total))
            ->all();
    }

    /**
     * Direct totals for the given categories, starting every one of them at
     * zero so a category with no spending appears in the results instead of
     * going missing.
     *
     * @param  Collection<int, ExpenseCategory>  $categories
     * @return array<int, string>
     */
    private function ownTotals(
        Collection $categories,
        DateTimeInterface|string|null $from,
        DateTimeInterface|string|null $to,
    ): array {
        /*
          * One pass over the expenses per request, not per asker. Six
          * components and the limit checker all want the period totalled
          * by category to answer different questions with it; the pass is
          * cheap per row and the same every time, so the first caller in
          * the request pays for it (D-070).
          */
        $totals = Memo::once(
            AnalyticsCache::key('calculator.own-totals.'.$this->rangeKey($from, $to)),
            fn () => $this->query($from, $to)
                ->selectRaw('expense_category_id, SUM(amount) as total')
                ->groupBy('expense_category_id')
                ->pluck('total', 'expense_category_id'),
        );

        return $categories
            ->mapWithKeys(fn (ExpenseCategory $category) => [
                $category->getKey() => Money::of($totals->get($category->getKey(), 0)),
            ])
            ->all();
    }

    /**
     * @return Collection<int, ExpenseCategory>
     */
    private function categories(): Collection
    {
        // The shape of the tree, four columns of it, read once per
        // request: folding a total up the tree needs the ancestors of
        // every category and nothing else about them.
        return Memo::once(
            AnalyticsCache::key('calculator.tree'),
            fn () => ExpenseCategory::query()->get(['id', 'parent_id', 'path', 'depth']),
        );
    }

    /**
     * A period as a memo key. Both ends are optional, and "no end" is a
     * different question from any dated one -- it means everything.
     */
    private function rangeKey(
        DateTimeInterface|string|null $from,
        DateTimeInterface|string|null $to,
    ): string {
        $part = function (DateTimeInterface|string|null $bound): string {
            if ($bound === null) {
                return 'any';
            }

            return $bound instanceof DateTimeInterface
                ? $bound->format('Y-m-d')
                : (string) $bound;
        };

        return $part($from).'..'.$part($to);
    }

    private function query(
        DateTimeInterface|string|null $from,
        DateTimeInterface|string|null $to,
    ): Builder {
        $query = Expense::query()->approved();

        if ($from !== null && $to !== null) {
            $query->between($from, $to);
        }

        return $query;
    }
}
