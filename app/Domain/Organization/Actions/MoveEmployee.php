<?php

namespace App\Domain\Organization\Actions;

use App\Domain\Organization\Exceptions\EmployeeException;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Organization\Models\EmployeeDepartment;
use App\Support\ActivityLogger;
use DateTimeInterface;

/**
 * Moves somebody to another team, from a day.
 *
 * This is the action the acceptance criterion of P12.7 is about: "an
 * employee moved department in a given month, so the reports of the
 * months before it stay on their old department". It writes a line of
 * history and changes nothing that is already there — which is what
 * keeps those reports where they were.
 *
 * Three dates it refuses, and one it accepts as something else:
 *
 * Before the first day, or after the last one, is a typed date. A
 * department against months somebody was not being paid for would be
 * read by P14.1 as a salary to file.
 *
 * The team they are already on is not a move. The history is read to find
 * out what changed, so a row that says nothing changed is a row that
 * makes it harder to read.
 *
 * And a second move dated on a day they have already been moved on is a
 * *correction* of that move rather than another one — somebody is not on
 * two teams on one morning, which is also what the unique index on the
 * table says.
 */
class MoveEmployee
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws EmployeeException
     */
    public function handle(Employee $employee, Department|int $department, DateTimeInterface|string|null $from = null): EmployeeDepartment
    {
        $day = Employee::day($from);
        $target = $department instanceof Department ? $department : Department::findOrFail($department);

        if ($day < $employee->started_on->toDateString()) {
            throw EmployeeException::moveBeforeStart($employee);
        }

        if ($employee->ended_on !== null && $day > $employee->ended_on->toDateString()) {
            throw EmployeeException::moveAfterExit($employee);
        }

        $employee->unsetRelation('assignments');

        $existing = $employee->assignments()->whereDate('from_date', $day)->first();
        $before = $employee->assignments()->whereDate('from_date', '<', $day)->first();

        // What this day already says, whether it says it in its own row or
        // inherits it from the move before.
        $current = $existing?->department_id ?? $before?->department_id;

        if ($current === $target->getKey()) {
            throw EmployeeException::sameDepartment($target);
        }

        $was = $current === null ? null : Department::find($current)?->name;

        $move = $existing ?? new EmployeeDepartment([
            'employee_id' => $employee->getKey(),
            'from_date' => $day,
        ]);

        $move->department_id = $target->getKey();
        $move->save();

        $employee->unsetRelation('assignments');

        // Recorded against the employee and not against the line of
        // history: the trail is read as "what happened to this person",
        // and a pivot row nobody can open is not an answer (§3-1).
        $this->log->record('updated', $employee, [
            'department' => ['from' => $was, 'to' => $target->name],
            'from_date' => ['from' => null, 'to' => $day],
        ]);

        return $move;
    }
}
