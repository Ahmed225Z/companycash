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
 * Records an expense.
 *
 * The expense is saved first and the limits are read afterwards, which is
 * the whole design: the figure in the warning is the total including the
 * money that just went in, and the save is never in question.
 */
class CreateExpense
{
    public const FIELDS = [
        'expense_category_id', 'title', 'amount', 'currency', 'spent_at',
        'payment_method', 'reference', 'beneficiary', 'notes', 'attachment_path',
    ];

    public function __construct(
        private readonly LimitChecker $limits,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ExpenseException
     */
    public function handle(array $attributes): ExpenseSaveResult
    {
        $attributes = Arr::only($attributes, self::FIELDS);

        $this->validate($attributes);

        // The column has a default, but the model would read back null
        // until it is refetched — and this is where default_currency in
        // the settings actually takes effect.
        $attributes['currency'] ??= setting('default_currency', 'EGP');

        $expense = new Expense($attributes);
        $expense->created_by = Auth::id();
        $expense->save();

        $this->log->record('created', $expense, [
            'amount' => ['from' => null, 'to' => $expense->amount],
            'expense_category_id' => ['from' => null, 'to' => $expense->expense_category_id],
        ]);

        return new ExpenseSaveResult(
            expense: $expense,
            warnings: $this->limits->warningsFor($expense->category, $expense->spent_at),
        );
    }

    /**
     * The schema cannot express "greater than zero" on both MySQL and
     * SQLite, so the rule lives here instead.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ExpenseException
     */
    private function validate(array $attributes): void
    {
        if (! Money::isPositive($attributes['amount'] ?? null)) {
            throw ExpenseException::nonPositiveAmount();
        }

        $categoryId = $attributes['expense_category_id'] ?? null;

        if ($categoryId === null || ExpenseCategory::query()->whereKey($categoryId)->doesntExist()) {
            throw ExpenseException::missingCategory();
        }
    }
}
