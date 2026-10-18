<?php

namespace App\Domain\Expenses\Services;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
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
        $totals = $this->query($from, $to)
            ->selectRaw('expense_category_id, SUM(amount) as total')
            ->groupBy('expense_category_id')
            ->pluck('total', 'expense_category_id');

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
        return ExpenseCategory::query()->get(['id', 'parent_id', 'path', 'depth']);
    }

    private function query(
        DateTimeInterface|string|null $from,
        DateTimeInterface|string|null $to,
    ): Builder {
        $query = Expense::query();

        if ($from !== null && $to !== null) {
            $query->between($from, $to);
        }

        return $query;
    }
}
