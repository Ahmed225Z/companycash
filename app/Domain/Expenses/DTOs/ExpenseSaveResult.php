<?php

namespace App\Domain\Expenses\DTOs;

use App\Domain\Expenses\Models\Expense;
use Illuminate\Support\Collection;

/**
 * A saved expense, plus anything the person should be told about it.
 *
 * The expense is always saved. Warnings describe limits the save pushed
 * past or close to — for the category it was filed under and for every
 * parent above it, since a parent's limit counts the whole branch.
 */
final readonly class ExpenseSaveResult
{
    /**
     * @param  Collection<int, LimitReport>  $warnings
     */
    public function __construct(
        public Expense $expense,
        public Collection $warnings,
    ) {}

    public function hasWarnings(): bool
    {
        return $this->warnings->isNotEmpty();
    }

    /**
     * @return Collection<int, LimitReport>
     */
    public function exceeded(): Collection
    {
        return $this->warnings->filter(fn (LimitReport $report) => $report->isExceeded())->values();
    }
}
