<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\Exceptions\CategoryException;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Support\ActivityLogger;

/**
 * Moves a category under a new parent, or out to the root.
 *
 * The tree service refuses anything that would make a cycle or push the
 * branch past the third level.
 */
class MoveCategory
{
    public function __construct(
        private readonly CategoryTreeService $tree,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @throws CategoryException
     */
    public function handle(ExpenseCategory $category, ?ExpenseCategory $parent): ExpenseCategory
    {
        if ($category->is_system) {
            throw CategoryException::systemCategory($category);
        }

        // And nothing moves into one either: the system band holds the
        // two categories other modules post to, and a third one somebody
        // dragged in would be read as one of them.
        if ($parent?->is_system) {
            throw CategoryException::systemCategory($parent);
        }

        $from = $category->parent_id;

        $this->tree->move($category, $parent);

        if ($from !== $category->parent_id) {
            $this->log->record('updated', $category, [
                'parent_id' => ['from' => $from, 'to' => $category->parent_id],
            ]);
        }

        return $category;
    }
}
