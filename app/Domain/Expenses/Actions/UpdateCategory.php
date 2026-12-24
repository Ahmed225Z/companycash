<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\Exceptions\CategoryException;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;

/**
 * Edits a category's own fields. Moving it belongs to MoveCategory.
 */
class UpdateCategory
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws CategoryException
     */
    public function handle(ExpenseCategory $category, array $attributes): ExpenseCategory
    {
        if ($category->is_system) {
            throw CategoryException::systemCategory($category);
        }

        $category->fill(Arr::only($attributes, CreateCategory::FIELDS));

        $changes = $this->log->pendingChanges($category);

        $category->save();

        if ($changes !== []) {
            $this->log->record('updated', $category, $changes);
        }

        return $category;
    }
}
