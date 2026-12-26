<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Services\Approval;
use App\Domain\Expenses\DTOs\ExpenseSaveResult;
use App\Domain\Expenses\Enums\SystemSource;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\LimitChecker;
use App\Domain\Organization\Models\Department;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Domain\Treasury\Models\Account;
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
    /**
     * What may be handed to this action.
     *
     * `system_source` is on the list and on no screen: the receivables
     * and the payroll run write expenses through this action like
     * everything else, and the column is how the row says which decision
     * raised it (§3-6). A form sends only what it validates, so nothing
     * a person fills in can set it.
     */
    public const FIELDS = [
        'expense_category_id', 'department_id', 'account_id', 'title', 'amount', 'currency',
        'spent_at', 'is_capital_funded', 'system_source', 'reference', 'beneficiary',
        'notes', 'attachment_path', 'employee_id', 'advance_month', 'payroll_line_id',
        'recurring_template_id', 'is_imported', 'import_batch_id',
    ];

    public function __construct(
        private readonly LimitChecker $limits,
        private readonly ActivityLogger $log,
        private readonly PeriodGuard $periods,
    ) {}

    /**
     * A reason is asked for only where the day falls in a closed month:
     * adding to its figures is as much an edit of it as changing one of
     * them (P12.11).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ExpenseException
     * @throws PeriodException
     */
    public function handle(array $attributes, ?string $reason = null): ExpenseSaveResult
    {
        $attributes = Arr::only($attributes, self::FIELDS);

        $this->validate($attributes);
        $this->periods->check($reason, $attributes['spent_at'] ?? null);

        // The column has a default, but the model would read back null
        // until it is refetched — and this is where default_currency in
        // the settings actually takes effect.
        $attributes['currency'] ??= setting('default_currency', 'EGP');

        // The department comes down from the category unless the movement
        // named one — which is what makes "every expense has a
        // department" true of the import and the restore as well as of
        // the form, without any of them having to ask.
        $attributes['department_id'] ??= Department::forCategory($attributes['expense_category_id']);

        if ($attributes['department_id'] === null) {
            throw ExpenseException::missingDepartment();
        }

        // And the account the same way: the default one is the system's
        // answer to "nobody said where the money came from", so the file,
        // the quick entry and the restore each get it without asking
        // (Account::default).
        $attributes['account_id'] ??= Account::default()?->getKey();

        if ($attributes['account_id'] === null) {
            throw ExpenseException::missingAccount();
        }

        $expense = new Expense($attributes);
        $expense->created_by = Auth::id();

        // In the figures from now, or waiting where it is above the
        // expenses' own threshold (D-085).
        Approval::file($expense);

        // Due is not the same as paid: a recurring expense waits for
        // somebody to say it left, whatever its amount (§3-8).
        if ($expense->system_source === SystemSource::Recurring) {
            $expense->status = ApprovalStatus::Draft;
            // Nobody recorded it, whoever's visit it was that ran the
            // templates: so anybody who approves may approve it.
            $expense->created_by = null;
        }
        $expense->save();

        // The whole record, not the two fields that interest this
        // screen: the trail is read by somebody asking what was
        // recorded, long after the screen has moved on (P12.2).
        $this->log->record('created', $expense, $this->log->arriving($expense), $reason);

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
