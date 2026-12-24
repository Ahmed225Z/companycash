<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\DTOs\CategoryRestoreResult;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Brings a category back from the trash, with its branch.
 */
class RestoreCategory
{
    public function __construct(
        private readonly CategoryTreeService $tree,
        private readonly ActivityLogger $log,
    ) {}

    public function handle(ExpenseCategory $category, bool $withDescendants = true): CategoryRestoreResult
    {
        return DB::transaction(function () use ($category, $withDescendants): CategoryRestoreResult {
            $category->restore();

            $restored = 0;

            if ($withDescendants) {
                $branch = ExpenseCategory::onlyTrashed()
                    ->where(fn ($query) => $query
                        ->where('path', $category->branch_path)
                        ->orWhere('path', 'like', $category->branch_path.'/%')
                    )
                    ->orderBy('depth')
                    ->get();

                foreach ($branch as $descendant) {
                    $descendant->restore();
                    $restored++;
                }
            }

            // A category whose parent is still in the trash would come back
            // invisible, so it comes back as a root instead.
            $promoted = false;

            if ($category->parent_id !== null && ExpenseCategory::query()->whereKey($category->parent_id)->doesntExist()) {
                $this->tree->move($category, null);
                $promoted = true;
            }

            $this->log->record('restored', $category, [
                ...$this->log->arriving($category),
                'descendants_restored' => ['from' => null, 'to' => $restored],
                'promoted_to_root' => ['from' => null, 'to' => $promoted],
            ]);

            return new CategoryRestoreResult(
                category: $category,
                descendantsRestored: $restored,
                promotedToRoot: $promoted,
            );
        });
    }
}
