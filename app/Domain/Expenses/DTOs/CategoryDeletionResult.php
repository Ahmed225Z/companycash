<?php

namespace App\Domain\Expenses\DTOs;

use App\Domain\Expenses\Enums\CategoryDeletionStrategy;

/**
 * What a delete actually did, for the message shown afterwards.
 */
final readonly class CategoryDeletionResult
{
    public function __construct(
        public CategoryDeletionStrategy $strategy,
        public int $categoriesDeleted,
        public int $childrenPromoted,
        /** Expenses now sitting under deleted categories — kept, never erased. */
        public int $expensesHidden,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'strategy' => $this->strategy->value,
            'categories_deleted' => $this->categoriesDeleted,
            'children_promoted' => $this->childrenPromoted,
            'expenses_hidden' => $this->expensesHidden,
        ];
    }
}
