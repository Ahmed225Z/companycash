<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\DTOs\ExpenseSaveResult;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Services\LimitChecker;
use App\Support\ActivityLogger;

/**
 * Brings an expense back from the trash.
 *
 * The money counts again from that moment, so the limits are re-read: a
 * restore can put a category back over its ceiling.
 */
class RestoreExpense
{
    public function __construct(
        private readonly LimitChecker $limits,
        private readonly ActivityLogger $log,
    ) {}

    public function handle(Expense $expense): ExpenseSaveResult
    {
        $expense->restore();

        $this->log->record('restored', $expense, [
            'amount' => ['from' => null, 'to' => $expense->amount],
        ]);

        return new ExpenseSaveResult(
            expense: $expense,
            warnings: $this->limits->warningsFor($expense->category()->first(), $expense->spent_at),
        );
    }
}
