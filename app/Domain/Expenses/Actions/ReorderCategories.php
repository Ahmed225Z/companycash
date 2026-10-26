<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\Exceptions\TreeException;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Support\ActivityLogger;

/**
 * Sets the order a level of the tree is read in.
 *
 * Reordering renumbers a whole level, but most of those rows were not
 * touched by anybody: dragging one category past another moves two or
 * three positions out of however many siblings there are. So the trail
 * gets a line for each row whose position actually changed, and nothing at
 * all when the order asked for is the order already stored — which is what
 * a drag that ends where it started amounts to.
 *
 * 'updated' rather than a verb of its own: the activity log's vocabulary is
 * fixed, and a row that sits in a different place than it did is a row that
 * was updated. The changes say which field, from what, to what, like every
 * other line in there.
 */
class ReorderCategories
{
    public function __construct(
        private readonly CategoryTreeService $tree,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @param  list<int>  $orderedIds  the siblings, in the order to read them
     *
     * @throws TreeException
     */
    public function handle(array $orderedIds): void
    {
        if ($orderedIds === []) {
            return;
        }

        $categories = ExpenseCategory::query()->findMany($orderedIds)->keyBy('id');

        $moved = [];

        foreach ($orderedIds as $position => $id) {
            $category = $categories->get($id);

            if ($category !== null && $category->sort_order !== $position) {
                $moved[$position] = $category;
            }
        }

        if ($moved === []) {
            return;
        }

        $this->tree->reorder($orderedIds);

        foreach ($moved as $position => $category) {
            $this->log->record('updated', $category, [
                // The service writes through instances of its own, so
                // these still hold the position the row came from.
                'sort_order' => ['from' => $category->sort_order, 'to' => $position],
            ]);
        }
    }
}
