<?php

namespace App\Domain\Organization\Actions;

use App\Domain\Organization\Exceptions\EmployeeException;
use App\Domain\Organization\Models\Employee;
use App\Domain\Organization\Models\EmployeeDepartment;
use App\Support\ActivityLogger;

/**
 * Takes a move out of somebody's history.
 *
 * For the transfer that was typed by mistake — the wrong team, or the
 * wrong person. Not for a transfer that happened: a move somebody
 * actually made is corrected by moving them again from the day the
 * correction applies, which is what keeps the months in between reading
 * the way they were lived.
 *
 * The first line is refused. It is the one CreateEmployee wrote on the
 * first day, and without it the months before the next transfer would
 * have no department at all — the one thing the history exists to
 * prevent. Somebody whose first team was wrong is moved on their start
 * date instead, which corrects that line in place (MoveEmployee).
 */
class CancelEmployeeMove
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws EmployeeException
     */
    public function handle(Employee $employee, EmployeeDepartment $move): void
    {
        $first = $employee->assignments()->reorder()->chronological()->first();

        if ($first !== null && $first->getKey() === $move->getKey()) {
            throw EmployeeException::firstMove($employee);
        }

        $was = $move->department?->name;
        $day = $move->from_date->toDateString();

        $move->delete();

        $employee->unsetRelation('assignments');

        $this->log->record('updated', $employee, [
            'department' => ['from' => $was, 'to' => $employee->departmentOn($day)?->name],
            'from_date' => ['from' => $day, 'to' => null],
        ]);
    }
}
