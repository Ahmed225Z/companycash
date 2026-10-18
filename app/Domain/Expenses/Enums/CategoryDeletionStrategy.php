<?php

namespace App\Domain\Expenses\Enums;

/**
 * What happens to a category's children when it is deleted.
 */
enum CategoryDeletionStrategy: string
{
    /** Children move up to take their parent's place in the tree. */
    case PromoteChildren = 'promote_children';

    /** The category and everything beneath it go to the trash together. */
    case DeleteBranch = 'delete_branch';

    public function label(): string
    {
        return __('categories.deletion.'.$this->value);
    }
}
