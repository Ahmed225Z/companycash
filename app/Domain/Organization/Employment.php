<?php

namespace App\Domain\Organization;

use App\Domain\Organization\Exceptions\EmployeeException;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Support\Money;
use DateTimeInterface;
use Illuminate\Support\Arr;

/**
 * What is true of an employee row however it is written.
 *
 * The three rules below are here and not on the form, because the form is
 * not the only thing that writes one: the old years come in through the
 * importer in P13, and P14 writes a row when somebody is hired from the
 * payroll sheet. A rule kept in a component is a rule those two do not
 * have.
 *
 * The rules themselves:
 *
 * A salary is a figure and never a float — Money::of is the only way into
 * a money column anywhere in this project.
 *
 * A commission rate belongs to somebody who sells, and it is a timeline
 * and not a column (P12.8): what the form hands over is a rate and the
 * day it starts, and the actions write a line. Clearing it when the flag
 * goes off is not tidying — a rate left on somebody who is not a
 * salesperson is a number P14.2 would have to decide whether to believe —
 * but it is cleared *from a day* and the months behind it keep theirs,
 * which is the whole reason the rate stopped being a column.
 *
 * And an account is one employee's. The commission travels from a client
 * to the account that sold to it and from there to this row (D-078), so
 * two rows on one account would be one commission paid twice.
 */
class Employment
{
    /**
     * The columns an employee row is written from.
     *
     * @var list<string>
     */
    public const FIELDS = [
        'user_id', 'name', 'job_title', 'started_on',
        'ended_on', 'salary', 'is_sales',
    ];

    /**
     * The attributes as the columns hold them.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function values(array $attributes): array
    {
        $attributes = Arr::only($attributes, self::FIELDS);

        foreach (['user_id', 'job_title', 'ended_on'] as $field) {
            if (array_key_exists($field, $attributes) && $attributes[$field] === '') {
                $attributes[$field] = null;
            }
        }

        if (array_key_exists('salary', $attributes)) {
            $attributes['salary'] = Money::of($attributes['salary']);
        }

        if (array_key_exists('started_on', $attributes)) {
            $attributes['started_on'] = Employee::day($attributes['started_on']);
        }

        if (array_key_exists('ended_on', $attributes) && $attributes['ended_on'] !== null) {
            $attributes['ended_on'] = Employee::day($attributes['ended_on']);
        }

        if (array_key_exists('is_sales', $attributes)) {
            $attributes['is_sales'] = (bool) $attributes['is_sales'];
        }

        return $attributes;
    }

    /**
     * The commission a form is handing over, and nothing at all where the
     * person does not sell.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function rate(array $attributes, bool $sells): ?string
    {
        if (! $sells) {
            return null;
        }

        $rate = $attributes['commission_rate'] ?? null;

        return $rate === null || $rate === '' ? null : (string) $rate;
    }

    /**
     * The day a commission starts being the commission.
     *
     * A hire with a rate starts on the day they started — a commission
     * before somebody was hired is not one anybody earned — and a rate
     * changed later starts on the day the form says, which is today
     * unless somebody typed otherwise.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function rateFrom(array $attributes, DateTimeInterface|string|null $fallback = null): string
    {
        $from = $attributes['commission_from'] ?? null;

        return Employee::day($from === null || $from === '' ? $fallback : $from);
    }

    /**
     * Whether a submitted rate is actually different from the one already
     * in force on that day.
     *
     * Compared as the timeline stores them, for the reason
     * Settings::trail compares its own: "2.5" from a form and "2.50" in
     * the table are not an edit, and a line that changes nothing is a
     * line somebody would later have to interpret.
     */
    public static function rateChanged(?string $submitted, ?string $inForce): bool
    {
        $submitted = $submitted === null ? null : number_format((float) $submitted, 2, '.', '');

        return $submitted !== $inForce;
    }

    /**
     * The team a new employee starts on.
     *
     * The shared department where nobody names one, for the reason an
     * expense gets the same answer (P12.3): "everybody has a department"
     * is only a promise the reports can rely on if the system can always
     * answer it.
     */
    public static function department(int|string|null $requested): ?int
    {
        if ($requested !== null && $requested !== '') {
            return (int) $requested;
        }

        return Department::shared()?->getKey();
    }

    /**
     * Refuses an account that already belongs to somebody else.
     *
     * @throws EmployeeException
     */
    public static function guardAccount(int|string|null $account, ?Employee $employee = null): void
    {
        if ($account === null || $account === '') {
            return;
        }

        $taken = Employee::query()
            ->where('user_id', (int) $account)
            ->when($employee?->exists, fn ($query) => $query->whereKeyNot($employee->getKey()))
            ->first();

        if ($taken !== null) {
            throw EmployeeException::accountTaken($taken);
        }
    }

    /**
     * Refuses a leaving date before the starting one.
     *
     * @throws EmployeeException
     */
    public static function guardDates(?string $started, ?string $ended): void
    {
        if ($started !== null && $ended !== null && $ended < $started) {
            throw EmployeeException::leftBeforeStarting();
        }
    }
}
