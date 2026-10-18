<?php

namespace App\Domain\Expenses\DTOs;

use App\Domain\Expenses\Models\ExpenseCategory;

/**
 * What came back out of the trash.
 */
final readonly class CategoryRestoreResult
{
    public function __construct(
        public ExpenseCategory $category,
        public int $descendantsRestored,
        /** True when the parent was still deleted, so this came back as a root. */
        public bool $promotedToRoot,
    ) {}
}
