<?php

namespace App\Domain\Payroll\Actions;

use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Services\KnownCategories;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Payroll\Exceptions\PayrollException;
use App\Domain\Payroll\Models\PayrollSheet;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Support\Money;

/**
 * An advance (§9): an expense in the employee's name, and the month it
 * comes back in.
 */
class GiveAdvance
{
    public function __construct(
        private readonly CreateExpense $expenses,
        private readonly KnownCategories $categories,
    ) {}

    /**
     * @param  string  $month  the month it comes off the salary, Y-m
     *
     * @throws PayrollException|ExpenseException|PeriodException
     */
    public function handle(
        Employee $employee,
        string $amount,
        string $paidOn,
        string $month,
        int|string|null $account = null,
        ?string $reason = null,
    ): Expense {
        if (! Money::isPositive($amount)) {
            throw PayrollException::nonPositiveAmount();
        }

        // A sheet that has been approved will never look at it again.
        if (PayrollSheet::of($month)?->isApproved()) {
            throw PayrollException::approved($month);
        }

        return $this->expenses->handle([
            'expense_category_id' => $this->categories->advancesOf($employee)->getKey(),
            'department_id' => $employee->departmentOn($paidOn)?->getKey() ?? Department::shared()?->getKey(),
            'account_id' => $account ?: null,
            'title' => __('payroll.posted.advance', ['month' => $month]),
            'beneficiary' => $employee->name,
            'employee_id' => $employee->getKey(),
            'advance_month' => $month.'-01',
            'amount' => $amount,
            'spent_at' => $paidOn,
        ], $reason)->expense;
    }
}
