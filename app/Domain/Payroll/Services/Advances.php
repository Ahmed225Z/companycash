<?php

namespace App\Domain\Payroll\Services;

use App\Domain\Expenses\Models\Expense;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * The advances still to come out of somebody's salary.
 *
 * An advance is an expense with a month on it (D-089): outstanding while
 * no payroll line has taken it.
 */
final class Advances
{
    /**
     * @return Builder<Expense>
     */
    public static function outstanding(?string $upTo = null): Builder
    {
        return Expense::query()
            ->approved()
            ->whereNotNull('employee_id')
            ->whereNotNull('advance_month')
            ->whereNull('payroll_line_id')
            // Late ones too: an advance the last sheet could not take is
            // still owed.
            ->when($upTo !== null, fn (Builder $query) => $query->whereDate('advance_month', '<=', $upTo.'-01'));
    }

    /**
     * @return array<int, string> employee => what this month takes
     */
    public static function dueIn(string $month): array
    {
        return self::outstanding($month)
            ->selectRaw('employee_id, SUM(amount) as total')
            ->groupBy('employee_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(int) $row->employee_id => Money::of($row->total)])
            ->all();
    }

    /**
     * §9's balance report: what each employee was advanced, what has come
     * back, and what is left.
     *
     * @return list<array{employee: string, given: string, settled: string, balance: string}>
     */
    public static function balances(): array
    {
        return Expense::query()
            ->approved()
            ->whereNotNull('advance_month')
            ->join('employees', 'employees.id', '=', 'expenses.employee_id')
            ->selectRaw('employees.name as employee, SUM(expenses.amount) as given')
            ->selectRaw('SUM(CASE WHEN expenses.payroll_line_id IS NULL THEN 0 ELSE expenses.amount END) as settled')
            ->groupBy('employees.id', 'employees.name')
            ->orderBy('employees.name')
            ->toBase()
            ->get()
            ->map(fn (object $row) => [
                'employee' => (string) $row->employee,
                'given' => Money::of($row->given),
                'settled' => Money::of($row->settled),
                'balance' => Money::subtract($row->given, $row->settled),
            ])
            ->all();
    }
}
