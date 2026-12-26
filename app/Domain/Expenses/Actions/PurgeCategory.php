<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\Exceptions\CategoryException;
use App\Domain\Expenses\Exceptions\TrashException;
use App\Domain\Expenses\Models\CategoryLimitOverride;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Support\ActivityLogger;
use App\Support\References;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Erases a category for good — when nothing is still standing on it.
 *
 * The schema says this already: expenses point at their category with a
 * restricted foreign key, "so a category that still holds spending can
 * only be soft-deleted, never erased from under its expenses". The same
 * goes for a branch — a category erased from above its children would
 * leave them as roots with a path naming a parent that no longer exists.
 *
 * What the database would answer with a constraint violation, this
 * answers with a sentence, and the trash screen reads the same two
 * questions a page at a time so the button is already disabled with the
 * reason next to it. Only the month's overrides go with the category:
 * they describe its limit and nothing else refers to them.
 */
class PurgeCategory
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * Why this category cannot be erased yet, if it cannot.
     *
     * @return list<string>
     */
    public function blockers(ExpenseCategory $category): array
    {
        return self::reasons(
            branch: $this->branch($category)->count(),
            // A template that files under it is as much a use of it as an
            // expense that has been.
            expenses: Expense::withTrashed()->forCategory($category)->count()
                + References::count('expense_category_id', $category->getKey(), ['recurring_templates']),
        );
    }

    /**
     * The same rules, read from counts somebody else has already made.
     *
     * The screen asks these two questions once for a whole page of rows
     * rather than twice per row, and has to reach the same verdict as the
     * action it is drawing the button for — so the verdict lives here and
     * both ways in lead to it.
     *
     * @return list<string>
     */
    public static function reasons(int $branch, int $expenses): array
    {
        $reasons = [];

        if ($branch > 0) {
            $reasons[] = 'branch';
        }

        if ($expenses > 0) {
            $reasons[] = 'expenses';
        }

        return $reasons;
    }

    /**
     * @throws CategoryException
     * @throws TrashException
     */
    public function handle(ExpenseCategory $category): void
    {
        if ($category->is_system) {
            throw CategoryException::systemCategory($category);
        }

        foreach ($this->blockers($category) as $reason) {
            throw $reason === 'branch'
                ? TrashException::categoryHasBranch()
                : TrashException::categoryHasExpenses();
        }

        DB::transaction(function () use ($category): void {
            $this->log->record('deleted', $category, [
                ...$this->log->departing($category),
                'permanent' => ['from' => false, 'to' => true],
            ]);

            // A limit for one month of a category that is about to stop
            // existing. Nothing else points at these.
            CategoryLimitOverride::query()
                ->where('expense_category_id', $category->getKey())
                ->delete();

            $category->forceDelete();
        });
    }

    /**
     * Everything under this category, trashed or not.
     *
     * Both ways down are checked: the path, which is how the tree is read
     * everywhere else, and parent_id, which is what the foreign key would
     * actually act on.
     *
     * @return Builder<ExpenseCategory>
     */
    private function branch(ExpenseCategory $category): Builder
    {
        $branch = $category->branch_path;

        return ExpenseCategory::withTrashed()->where(fn (Builder $query) => $query
            ->where('parent_id', $category->getKey())
            ->orWhere('path', $branch)
            ->orWhere('path', 'like', $branch.'/%')
        );
    }
}
