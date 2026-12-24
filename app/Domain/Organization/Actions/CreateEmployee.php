<?php

namespace App\Domain\Organization\Actions;

use App\Domain\Organization\Employment;
use App\Domain\Organization\Exceptions\EmployeeException;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Hires somebody.
 *
 * Two rows and not one: the employee, and the first line of their
 * department history, dated the day they started. That pairing is the
 * whole reason the history can be trusted later — an employee whose
 * history begins at their second transfer has months with no department
 * at all, and a report over those months would have to guess.
 *
 * Which team, when the caller does not say, is Employment::department's
 * answer: the shared one, the same reading an expense gets.
 *
 * A commission, where this person has one, is a third row — the first
 * line of their rate, dated the day they started. The rate stopped being
 * a column in P12.8 for the same reason the department never was one: a
 * figure with a single value has a single date, and the months behind it
 * would move with it.
 */
class CreateEmployee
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
    public function handle(array $attributes): Employee
    {
        $values = Employment::values($attributes);
        $values['started_on'] ??= Employee::day();
        $values['is_sales'] ??= false;

        $department = Employment::department($attributes['department_id'] ?? null);

        Employment::guardAccount($values['user_id'] ?? null);
        Employment::guardDates($values['started_on'], $values['ended_on'] ?? null);

        $rate = Employment::rate($attributes, $values['is_sales']);

        $employee = new Employee($values);

        return DB::transaction(function () use ($employee, $department, $rate, $attributes) {
            $employee->save();

            if ($department !== null) {
                $employee->assignments()->create([
                    'department_id' => $department,
                    'from_date' => $employee->started_on->toDateString(),
                ]);
            }

            // The department is a row of its own, so the trail is told
            // about it by name: a created line that lists every column
            // and not the team would be a line that cannot answer where
            // this person started.
            $this->log->record('created', $employee, $this->log->arriving($employee) + [
                'department' => ['from' => null, 'to' => Department::find($department)?->name],
            ]);

            // After the line that says somebody was hired, so the trail
            // reads in the order it happened: hired, then on this rate
            // from this day.
            if ($rate !== null) {
                $this->rates->handle(
                    Employee::COMMISSION_RATE,
                    $rate,
                    Employment::rateFrom($attributes, $employee->started_on),
                    $employee,
                );
            }

            return $employee;
        });
    }
}
