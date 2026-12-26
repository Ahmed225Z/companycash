<?php

namespace App\Domain\Organization\Exceptions;

use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Support\Format;
use RuntimeException;

/**
 * A refusal the person on the screen is meant to read.
 *
 * Five of them, and each one is a date or a link that cannot be true
 * rather than a rule somebody invented:
 *
 * One account is one employee. The commission in P14.2 travels from a
 * client to the account that sold to it and from there to an employee, so
 * an account on two employee rows would be a commission paid twice — and
 * the answer names the employee who already holds it, because the next
 * thing anybody does is go and look for them.
 *
 * A history cannot start before the first day or carry on after the last
 * one. A move dated outside the employment is a typed date, and storing
 * it quietly would put a department against months the person was not
 * being paid for.
 *
 * A move to the team they are already on is not a move: it would leave a
 * line in the history saying nothing happened, which is exactly what a
 * history is read to find out.
 *
 * And the first line stays. Without it the months before the next
 * transfer have no department at all.
 *
 * Each refusal also carries the field it is about, so a drawer can show
 * it where the reader is looking instead of as a toast that fades while
 * the form still holds the row. The message itself is written for the
 * reader, like ClientException's (D-023).
 */
class EmployeeException extends RuntimeException
{
    /**
     * The form field this refusal belongs against.
     */
    public string $field = 'name';

    public static function accountTaken(Employee $employee): self
    {
        return self::about('user_id', __('employees.errors.account_taken', [
            'name' => $employee->name,
        ]));
    }

    public static function leftBeforeStarting(): self
    {
        return self::about('ended_on', __('employees.errors.left_before_starting'));
    }

    public static function moveBeforeStart(Employee $employee): self
    {
        return self::about('from_date', __('employees.errors.move_before_start', [
            'date' => Format::date($employee->started_on),
        ]));
    }

    public static function moveAfterExit(Employee $employee): self
    {
        return self::about('from_date', __('employees.errors.move_after_exit', [
            'date' => Format::date($employee->ended_on),
        ]));
    }

    public static function sameDepartment(Department $department): self
    {
        return self::about('department_id', __('employees.errors.same_department', [
            'name' => $department->name,
        ]));
    }

    public static function firstMove(Employee $employee): self
    {
        return self::about('from_date', __('employees.errors.first_move', [
            'date' => Format::date($employee->started_on),
        ]));
    }

    public static function inUse(Employee $employee, int $rows): self
    {
        return new self(__('employees.errors.in_use', ['name' => $employee->name, 'count' => $rows]));
    }

    private static function about(string $field, string $message): self
    {
        $exception = new self($message);
        $exception->field = $field;

        return $exception;
    }
}
