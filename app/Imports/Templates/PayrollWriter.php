<?php

namespace App\Imports\Templates;

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Organization\Models\Department;
use App\Domain\Payroll\Actions\ApprovePayroll;
use App\Domain\Payroll\Exceptions\PayrollException;
use App\Domain\Payroll\Models\PayrollLine;
use App\Domain\Payroll\Models\PayrollSheet;
use App\Imports\Lookup;
use App\Imports\RowProblem;
use App\Imports\Rules;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The payroll of the past (P13.7): each month's sheet, already approved,
 * and the salary expenses an approval files.
 */
final class PayrollWriter extends TemplateWriter
{
    public function __construct(
        private readonly Lookup $lookup,
        private readonly ApprovePayroll $approve,
    ) {}

    public function write(array $cells, int $batch): void
    {
        $month = Rules::month($cells['month']);

        if ($month > today()->format('Y-m')) {
            throw PayrollException::future($month);
        }

        $employee = $this->lookup->employee($cells['employee']);
        $department = $this->department($cells, $month);

        $sheet = $this->sheet($month);

        if ($sheet->lines()->where('employee_id', $employee->getKey())->exists()) {
            throw PayrollException::duplicate($employee, $month);
        }

        $line = $sheet->lines()->create([
            'employee_id' => $employee->getKey(),
            'department_id' => $department->getKey(),
            'salary' => Rules::figure($cells['salary']),
            'bonus' => Rules::figure($cells['bonus']),
            'deduction' => Rules::figure($cells['deduction']),
            'commission' => 0,
            'advance' => 0,
            'import_batch_id' => $batch,
        ]);

        if (! Money::isPositive($line->net())) {
            throw RowProblem::because(__('imports.errors.nothing_paid', ['value' => $employee->name]));
        }

        $this->approve->post($line->load(['employee', 'department']), $sheet, null, batch: $batch);
    }

    public function figure(array $cells): ?array
    {
        return [
            Rules::month($cells['month'], guarded: false),
            $this->department($cells, Rules::month($cells['month'], guarded: false))->slug,
            Money::subtract(
                Money::add(Rules::figure($cells['salary']), Rules::figure($cells['bonus'])),
                Rules::figure($cells['deduction']),
            ),
        ];
    }

    public function system(array $months): array
    {
        return $this->tabulate(PayrollLine::query()
            ->join('payroll_sheets', 'payroll_sheets.id', '=', 'payroll_lines.payroll_sheet_id')
            ->join('departments', 'departments.id', '=', 'payroll_lines.department_id')
            ->where('payroll_sheets.status', ApprovalStatus::Approved->value)
            ->whereIn(DB::raw('substr(payroll_sheets.month, 1, 7)'), $months)
            ->selectRaw('substr(payroll_sheets.month, 1, 7) as month, departments.slug as label')
            ->selectRaw('SUM(salary + bonus + commission - deduction) as total')
            ->groupByRaw('substr(payroll_sheets.month, 1, 7), departments.slug')
            ->toBase()
            ->get());
    }

    public function labels(): array
    {
        return Department::query()->get()->mapWithKeys(fn (Department $department) => [$department->slug => $department->name])->all();
    }

    /**
     * The team they were on then, which is not always the one they are on
     * now: the file says it, or their history does.
     *
     * @param  array<string, string>  $cells
     */
    private function department(array $cells, string $month): Department
    {
        return $cells['department'] !== ''
            ? $this->lookup->department($cells['department'])
            : ($this->lookup->employee($cells['employee'])->departmentOn(Carbon::parse($month.'-01')->endOfMonth())
                ?? Department::shared());
    }

    /**
     * The month's sheet, approved.
     *
     * A draft somebody opened and never approved gives way to the file:
     * opening the screen on an old month is enough to make one.
     */
    private function sheet(string $month): PayrollSheet
    {
        $sheet = PayrollSheet::of($month) ?? new PayrollSheet(['month' => $month.'-01']);

        if ($sheet->isApproved()) {
            return $sheet;
        }

        if ($sheet->exists) {
            $sheet->lines()->delete();
        }

        $sheet->fill([
            'status' => ApprovalStatus::Approved,
            'approved_by' => Auth::id(),
            'approved_at' => now(),
            'is_imported' => true,
        ])->save();

        return $sheet;
    }
}
