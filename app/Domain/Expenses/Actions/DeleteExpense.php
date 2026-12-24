<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Support\ActivityLogger;

/**
 * Sends an expense to the trash. Totals drop immediately; the row stays.
 */
class DeleteExpense
{
    public function __construct(
        private readonly ActivityLogger $log,
        private readonly PeriodGuard $periods,
    ) {}

    /**
     * @throws ExpenseException
     * @throws PeriodException where the month is closed and no reason was given
     */
    public function handle(Expense $expense, ?string $reason = null): Expense
    {
        // The row belongs to the decision that raised it (§7, P14.1):
        // deleting it here would leave that decision pointing at
        // nothing.
        if ($expense->system_source !== null) {
            throw ExpenseException::systemGenerated();
        }

        $this->periods->check($reason, $expense->spent_at);

        // Read before the delete: the line keeps the record as it stood,
        // which is the only copy of it a reader has once the row is gone
        // for good from the trash.
        $values = $this->log->departing($expense);

        $expense->delete();

        $this->log->record('deleted', $expense, $values, $reason);

        return $expense;
    }
}
