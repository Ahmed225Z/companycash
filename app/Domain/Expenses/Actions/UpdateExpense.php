<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Approvals\Services\Approval;
use App\Domain\Expenses\DTOs\ExpenseSaveResult;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\LimitChecker;
use App\Domain\Organization\Models\Department;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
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
        private readonly PeriodGuard $periods,
    ) {}

    /**
     * A reason travels with the change and is kept on the line. It is
     * demanded where the month is closed — the one the expense was in or
     * the one it is being moved to — and welcome anywhere else (P12.11).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ExpenseException
     * @throws PeriodException
     */
    public function handle(Expense $expense, array $attributes, ?string $reason = null): ExpenseSaveResult
    {
        $attributes = Arr::only($attributes, CreateExpense::FIELDS);

        $this->validate($attributes, $expense);
        $this->periods->check($reason, $expense->spent_at, $attributes['spent_at'] ?? null);

        // A movement that is handed no department keeps the one it has:
        // re-reading the category on every edit would quietly move an
        // expense somebody had deliberately filed elsewhere. Handed an
        // empty one, it goes back to what its category suggests — the
        // only way back from an override.
        if (array_key_exists('department_id', $attributes) && $attributes['department_id'] === null) {
            $attributes['department_id'] = Department::forCategory(
                $attributes['expense_category_id'] ?? $expense->expense_category_id
            );

            if ($attributes['department_id'] === null) {
                throw ExpenseException::missingDepartment();
            }
        }

        $expense->fill($attributes);
        Approval::refile($expense);
        $expense->updated_by = Auth::id();

        $changes = $this->log->pendingChanges($expense);

        $expense->save();

        if ($changes !== []) {
            $this->log->record('updated', $expense, $changes, $reason);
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
        // Raised by another module, which owns the figure on it.
        if ($expense->isSystemOwned()) {
            throw ExpenseException::systemGenerated();
        }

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
