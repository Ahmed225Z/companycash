<?php

namespace App\Domain\Organization\Actions;

use App\Domain\Organization\Exceptions\EmployeeException;
use App\Domain\Organization\Models\Employee;
use App\Domain\Settings\Models\SettingLine;
use App\Support\ActivityLogger;
use App\Support\References;
use Illuminate\Support\Facades\DB;

/**
 * Removes an employee.
 *
 * A hard delete and no trash, the same reading as an account's and a
 * client's: what this removes is a row somebody typed by mistake.
 * Somebody who actually worked here is given a leaving date instead —
 * their salaries are history, their department history is read by the
 * months it covers, and P14.7 reports on the people who have left.
 *
 * The department history goes with them, which the foreign key does
 * (cascade), and so does the timeline of their commission — which has no
 * foreign key to do it, because one table holds every rate in the system
 * (P12.8). The rate in force is written into the trail line first: a
 * figure that only existed on a timeline would otherwise leave with the
 * row and leave nothing behind saying what it was. There is no refusal here yet because nothing in the database
 * points at an employee until the payroll arrives: P14.1 writes a salary
 * expense per employee and P14.3 makes them the beneficiary of one, and
 * from that day this is refused exactly as a source with clients behind
 * it is. Writing the check today against tables that do not exist would
 * be writing a guess rather than a guard (the reading P12.6 took).
 */
class DeleteEmployee
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws EmployeeException
     */
    public function handle(Employee $employee): void
    {
        $rows = References::count('employee_id', $employee->getKey(), ['payroll_lines', 'expenses'])
            + References::count('sales_employee_id', $employee->getKey(), ['income_entries']);

        if ($rows > 0) {
            throw EmployeeException::inUse($employee, $rows);
        }

        // Read before the row goes, so the trail keeps what it said.
        $departing = $this->log->departing($employee) + [
            'department' => ['from' => $employee->departmentOn()?->name, 'to' => null],
            Employee::COMMISSION_RATE => ['from' => $employee->commissionRateOn(), 'to' => null],
        ];

        DB::transaction(function () use ($employee) {
            $employee->assignments()->delete();

            SettingLine::query()->ownedBy($employee)->delete();

            $employee->delete();
        });

        $this->log->record('deleted', $employee, $departing);
    }
}
