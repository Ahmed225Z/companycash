<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\Models\Expense;
use App\Support\ActivityLogger;

/**
 * Sends an expense to the trash. Totals drop immediately; the row stays.
 */
class DeleteExpense
{
    public function __construct(private readonly ActivityLogger $log) {}

    public function handle(Expense $expense): Expense
    {
        $expense->delete();

        $this->log->record('deleted', $expense, [
            'amount' => ['from' => $expense->amount, 'to' => null],
        ]);

        return $expense;
    }
}
