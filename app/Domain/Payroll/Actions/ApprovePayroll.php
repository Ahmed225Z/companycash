<?php

namespace App\Domain\Payroll\Actions;

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Enums\SystemSource;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Services\KnownCategories;
use App\Domain\Payroll\Exceptions\PayrollException;
use App\Domain\Payroll\Models\PayrollLine;
use App\Domain\Payroll\Models\PayrollSheet;
use App\Domain\Payroll\Services\Advances;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Approve the month and raise its expenses (§9): one per person for the
 * salary, in their department's line, and one for the commission.
 */
class ApprovePayroll
{
    public function __construct(
        private readonly CreateExpense $expenses,
        private readonly KnownCategories $categories,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @throws PayrollException|ExpenseException|PeriodException
     */
    public function handle(PayrollSheet $sheet, int|string|null $account = null, ?string $reason = null): PayrollSheet
    {
        $month = $sheet->month->format('Y-m');

        if ($sheet->isApproved()) {
            throw PayrollException::approved($month);
        }

        if ($sheet->month->isAfter(today())) {
            throw PayrollException::future($month);
        }

        $lines = $sheet->lines()->with(['employee', 'department'])->get();

        if ($lines->isEmpty()) {
            throw PayrollException::empty();
        }

        return DB::transaction(function () use ($sheet, $lines, $account, $reason, $month) {
            foreach ($lines as $line) {
                $this->post($line, $sheet, $account ?: null, $reason);

                if (Money::isPositive($line->advance)) {
                    Advances::outstanding($month)
                        ->where('employee_id', $line->employee_id)
                        ->update(['payroll_line_id' => $line->getKey()]);
                }
            }

            $sheet->fill([
                'status' => ApprovalStatus::Approved,
                'account_id' => $account ?: null,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            $changes = $this->log->pendingChanges($sheet);

            $sheet->save();

            $this->log->record('updated', $sheet, $changes, $reason);

            return $sheet;
        });
    }

    /**
     * Raise what one line pays, and nothing for what it does not.
     *
     * @throws PayrollException|ExpenseException|PeriodException
     */
    public function post(PayrollLine $line, PayrollSheet $sheet, int|string|null $account, ?string $reason = null, ?int $batch = null): void
    {
        $postings = $line->postings();

        if (Money::greaterThan(0, $postings['commission'])) {
            throw PayrollException::negative($line->employee);
        }

        $end = $sheet->month->copy()->endOfMonth()->startOfDay();
        $month = $sheet->month->format('Y-m');

        foreach (array_filter($postings, fn (string $sum) => Money::isPositive($sum)) as $kind => $amount) {
            $this->expenses->handle([
                'expense_category_id' => ($kind === 'salary'
                    ? $this->categories->salariesOf($line->department)
                    : $this->categories->commissions())->getKey(),
                'department_id' => $line->department_id,
                'account_id' => $account,
                'title' => __('payroll.posted.'.$kind, ['month' => $month]),
                'beneficiary' => $line->employee->name,
                'employee_id' => $line->employee_id,
                'payroll_line_id' => $line->getKey(),
                'amount' => $amount,
                'spent_at' => ($end->isFuture() ? today() : $end)->toDateString(),
                'system_source' => SystemSource::Payroll,
                'notes' => $line->note,
                'is_imported' => $batch !== null,
                'import_batch_id' => $batch,
            ], $reason);
        }
    }
}
