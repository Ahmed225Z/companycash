<?php

namespace App\Domain\Payroll\Services;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Payroll\Models\PayrollSheet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The month's sheet, with everybody who worked in it on it.
 */
final class PayrollBuilder
{
    public function __construct(private readonly Commissions $commissions) {}

    /**
     * Open the sheet, or bring a draft up to date.
     *
     * What the system knows is re-read every time — who is employed, the
     * commission, the advances due — and what a person typed is left
     * alone. An approved sheet is never touched.
     */
    public function open(string $month): PayrollSheet
    {
        $start = Carbon::parse($month.'-01');

        return DB::transaction(function () use ($month, $start) {
            $sheet = PayrollSheet::of($month) ?? PayrollSheet::create(['month' => $start->toDateString()]);

            if ($sheet->isApproved()) {
                return $sheet;
            }

            $end = $start->copy()->endOfMonth();
            $staff = $this->staff($start, $end);
            $departments = Employee::departmentIdsOn($end);
            $shared = Department::shared()?->getKey();
            $commissions = $this->commissions->in(DateRange::custom($start, $end))['people'];
            $advances = Advances::dueIn($month);

            $sheet->lines()->whereNotIn('employee_id', $staff->modelKeys())->delete();
            $lines = $sheet->lines()->get()->keyBy('employee_id');

            foreach ($staff as $employee) {
                $id = $employee->getKey();
                $line = $lines->get($id) ?? $sheet->lines()->make([
                    'employee_id' => $id,
                    'salary' => $employee->salary,
                    'bonus' => 0,
                    'deduction' => 0,
                ]);

                $line->fill([
                    'department_id' => $departments[$id] ?? $shared,
                    'commission' => $commissions[$id]['commission'] ?? '0.00',
                    'advance' => $advances[$id] ?? '0.00',
                ])->save();
            }

            return $sheet;
        });
    }

    /**
     * Anybody employed on any day of the month: somebody who left on the
     * 10th is owed for ten days of it.
     *
     * @return Collection<int, Employee>
     */
    private function staff(Carbon $start, Carbon $end): Collection
    {
        return Employee::query()
            ->whereDate('started_on', '<=', $end->toDateString())
            ->where(fn ($query) => $query
                ->whereNull('ended_on')
                ->orWhereDate('ended_on', '>=', $start->toDateString()))
            ->ordered()
            ->get();
    }
}
