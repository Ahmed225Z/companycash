<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\DTOs\CategoryDeletionImpact;
use App\Domain\Expenses\DTOs\CategoryDeletionResult;
use App\Domain\Expenses\Enums\CategoryDeletionStrategy;
use App\Domain\Expenses\Exceptions\CategoryException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a category and decides what happens to what hangs off it.
 *
 * Deletes are soft throughout. A category carrying spending is never
 * erased: the expenses stay where they are and come back with it.
 */
class DeleteCategory
{
    public function __construct(
        private readonly CategoryTreeService $tree,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * What this delete would touch — read before asking for confirmation.
     */
    public function impact(ExpenseCategory $category): CategoryDeletionImpact
    {
        $descendantIds = $category->descendants()->pluck('id');

        return new CategoryDeletionImpact(
            children: $category->children()->count(),
            descendants: $descendantIds->count(),
            ownExpenses: Expense::query()->forCategory($category)->count(),
            branchExpenses: Expense::query()
                ->whereIn('expense_category_id', $descendantIds->push($category->getKey()))
                ->count(),
        );
    }

    /**
     * @throws CategoryException
     */
    public function handle(
        ExpenseCategory $category,
        CategoryDeletionStrategy $strategy = CategoryDeletionStrategy::PromoteChildren,
    ): CategoryDeletionResult {
        if ($category->is_system) {
            throw CategoryException::systemCategory($category);
        }

        $impact = $this->impact($category);

        return DB::transaction(function () use ($category, $strategy, $impact): CategoryDeletionResult {
            $promoted = 0;
            $deleted = 1;
            $hidden = $impact->ownExpenses;

            if ($strategy === CategoryDeletionStrategy::PromoteChildren) {
                $parent = $category->parent;

                foreach ($category->children()->get() as $child) {
                    $this->tree->move($child, $parent);
                    $promoted++;
                }
            } else {
                // Deepest first, so nothing is left pointing at a parent
                // that has already gone.
                $branch = $category->descendants()->orderByDesc('depth')->get();

                foreach ($branch as $descendant) {
                    $descendant->delete();

                    // A line each, not one for the branch: the trash
                    // screen names who deleted every row it lists, and a
                    // child swept along with its parent was deleted by
                    // somebody too.
                    $this->log->record('deleted', $descendant, [
                        ...$this->log->departing($descendant),
                        'with_parent' => ['from' => null, 'to' => $category->getKey()],
                    ]);
                }

                $deleted += $branch->count();
                $hidden = $impact->branchExpenses;
            }

            $category->delete();

            $this->log->record('deleted', $category, [
                ...$this->log->departing($category),
                'strategy' => ['from' => null, 'to' => $strategy->value],
                'categories_deleted' => ['from' => null, 'to' => $deleted],
            ]);

            return new CategoryDeletionResult(
                strategy: $strategy,
                categoriesDeleted: $deleted,
                childrenPromoted: $promoted,
                expensesHidden: $hidden,
            );
        });
    }
}
