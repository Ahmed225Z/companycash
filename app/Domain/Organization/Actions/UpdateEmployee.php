<?php

namespace App\Domain\Organization\Actions;

use App\Domain\Organization\Employment;
use App\Domain\Organization\Exceptions\EmployeeException;
use App\Domain\Organization\Models\Employee;
use App\Domain\Organization\Models\EmployeeDepartment;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Edits an employee.
 *
 * The same rules as on the way in — the salary is a decimal, a rate
 * belongs to somebody who sells, an account is one employee's, and
 * nobody leaves before they start (see Employment).
 *
 * The department is not here. Moving somebody is MoveEmployee, because it
 * writes history rather than changing a field, and a form that edited the
 * current team would quietly rewrite the months behind it.
 *
 * The commission is here, but it is not a field either: what arrives is a
 * rate and the day it starts, and what is written is a line on that
 * person's timeline (P12.8). So a rise is a new line and the months
 * before it keep the old figure, a correction to a line already dated
 * today replaces it, and switching the sales flag off writes "no rate"
 * from today rather than wiping what somebody earned last month. A rate
 * that has not actually changed writes nothing at all.
 *
 * What this does touch is the *first* line of that history. The history
 * has to start on the first day (see CreateEmployee), so a starting date
 * that moves takes day one with it: lines before the new first day are
 * gone, and the team in force on that day keeps it. Changing a date
 * nobody can move is worse than the edit it refuses — a start date
 * corrected from March to February with the history left behind would
 * leave February with no department at all.
 */
class UpdateEmployee
{
    public function __construct(
        private readonly ActivityLogger $log,
        private readonly RecordSettingValue $rates,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws EmployeeException
     */
    public function handle(Employee $employee, array $attributes): Employee
    {
        $values = Employment::values($attributes);

        Employment::guardAccount($values['user_id'] ?? null, $employee);

        $employee->fill($values);

        Employment::guardDates(
            $employee->started_on?->toDateString(),
            $employee->ended_on?->toDateString(),
        );

        $changes = $this->log->pendingChanges($employee);
        $moved = $employee->isDirty('started_on');

        return DB::transaction(function () use ($employee, $changes, $moved, $attributes) {
            $employee->save();

            if ($moved) {
                $this->realign($employee);
            }

            if ($changes !== []) {
                $this->log->record('updated', $employee, $changes);
            }

            $this->commission($employee, $attributes);

            return $employee;
        });
    }

    /**
     * The commission, where this edit says anything about it.
     *
     * Three cases, and the quiet one matters most: a form that submits
     * the rate it was shown writes no line, so opening the drawer and
     * saving a name does not date a rate nobody touched.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function commission(Employee $employee, array $attributes): void
    {
        $asked = array_key_exists('commission_rate', $attributes);

        if (! $asked && $employee->is_sales) {
            return;
        }

        $day = Employment::rateFrom($attributes);
        $submitted = Employment::rate($attributes, $employee->is_sales);
        $inForce = $employee->commissionRateOn($day);

        // Somebody who no longer sells has no rate from today. Nothing to
        // write where they had none to begin with.
        if (! $employee->is_sales && $inForce === null) {
            return;
        }

        if (! Employment::rateChanged($submitted, $inForce)) {
            return;
        }

        $this->rates->handle(Employee::COMMISSION_RATE, $submitted, $day, $employee);
    }

    /**
     * Puts the history back on the first day after that day has moved.
     *
     * The team in force on the new first day is the one that keeps it:
     * read before anything is deleted, so a start date pulled backwards
     * keeps the department the person actually started in rather than
     * whichever row happens to survive.
     */
    private function realign(Employee $employee): void
    {
        $employee->unsetRelation('assignments');

        $day = $employee->started_on->toDateString();
        // Reordered, because the relation itself reads newest first and
        // this one is read in the order the moves happened.
        $history = $employee->assignments()->reorder()->chronological()->get();

        if ($history->isEmpty()) {
            return;
        }

        // The team they started in: the last move on or before the new
        // first day, or the earliest one there is if the date moved back
        // behind the whole history.
        $first = $history->last(
            fn (EmployeeDepartment $move) => $move->from_date->toDateString() <= $day
        ) ?? $history->first();

        // What used to carry day one goes with the rows that now predate
        // the employment, so day one stays a single row.
        $employee->assignments()
            ->where(fn ($query) => $query
                ->whereDate('from_date', '<', $day)
                ->orWhere('id', $first->getKey())
            )
            ->delete();

        $employee->assignments()->create([
            'department_id' => $first->department_id,
            'from_date' => $day,
        ]);

        $employee->unsetRelation('assignments');
    }
}
