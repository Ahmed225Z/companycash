<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\DTOs\ExpenseSaveResult;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\LimitChecker;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

/**
 * Edits an expense.
 *
 * Warnings are read for the category the expense now sits under, after
 * the change — moving money between categories can clear a warning in one
 * place and raise it in another.
 */
class UpdateExpense
{
    public function __construct(
        private readonly LimitChecker $limits,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ExpenseException
     */
    public function handle(Expense $expense, array $attributes): ExpenseSaveResult
    {
        $attributes = Arr::only($attributes, CreateExpense::FIELDS);

        $this->validate($attributes, $expense);

        $expense->fill($attributes);
        $expense->updated_by = Auth::id();

        $changes = $this->log->pendingChanges($expense);

        $expense->save();

        if ($changes !== []) {
            $this->log->record('updated', $expense, $changes);
        }

        return new ExpenseSaveResult(
            expense: $expense,
            warnings: $this->limits->warningsFor($expense->category()->first(), $expense->spent_at),
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ExpenseException
     */
    private function validate(array $attributes, Expense $expense): void
    {
        if (array_key_exists('amount', $attributes) && ! Money::isPositive($attributes['amount'])) {
            throw ExpenseException::nonPositiveAmount();
        }

        if (array_key_exists('expense_category_id', $attributes)) {
            $categoryId = $attributes['expense_category_id'];

            if ($categoryId === null || ExpenseCategory::query()->whereKey($categoryId)->doesntExist()) {
                throw ExpenseException::missingCategory();
            }
        }
    }
}
