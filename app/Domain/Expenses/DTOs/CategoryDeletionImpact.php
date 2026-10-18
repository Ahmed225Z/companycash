<?php

namespace App\Domain\Expenses\DTOs;

/**
 * What deleting a category would touch.
 *
 * Read before the confirmation dialog, so the person is told how much
 * spending hangs off the category rather than finding out afterwards.
 */
final readonly class CategoryDeletionImpact
{
    public function __construct(
        public int $children,
        public int $descendants,
        public int $ownExpenses,
        public int $branchExpenses,
    ) {}

    public function hasChildren(): bool
    {
        return $this->children > 0;
    }

    public function hasExpenses(): bool
    {
        return $this->branchExpenses > 0;
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'children' => $this->children,
            'descendants' => $this->descendants,
            'own_expenses' => $this->ownExpenses,
            'branch_expenses' => $this->branchExpenses,
        ];
    }
}
