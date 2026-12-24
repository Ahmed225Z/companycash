<?php

namespace App\Domain\Organization\Models;

use App\Domain\Settings\Timeline;
use App\Models\User;
use Database\Factories\EmployeeFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Somebody the company pays.
 *
 * The payroll is P14; this is the row it will be built on, and the row
 * three other phases point at — the beneficiary of a salary or an advance
 * (P14.3), the salesperson a commission is owed to (P14.2), and the team
 * a profit is read by (P14.4).
 *
 * Two questions are answered here rather than in the screens, because
 * both have to give the same answer wherever they are asked:
 *
 * `departmentOn()` is the phase's whole point. An employee's department
 * is a history (see EmployeeDepartment), so the department is always
 * asked *about a date*: the last move on or before it. A report for March
 * asks about March and gets March's answer, whatever has happened since,
 * which is the acceptance criterion written as a method.
 *
 * `commissionRateOn()` is the third, and it is a reading and not a column
 * any more. A commission is a rate, and §2's seventh principle gives
 * every rate a date of effect — so a rise agreed in July leaves June's
 * commission where it was, and the report for June can still be defended
 * in December (P12.8, D-080). The rate lives in `settings_history` with
 * every other rate in the system, and `commissionRatesOn()` reads all of
 * them for one month in one query, the way the payroll sheet in P14.1
 * will ask.
 *
 * `forSalesUser()` is the bridge P12.6 left to this phase. A client names
 * the account that sold to them (`clients.sales_user_id`), and the
 * commission is owed to an employee, so this is the one step between
 * them — and it returns null without complaint, because a salesperson
 * with an account and no employee row is an ordinary state the commission
 * report has to report rather than crash on (D-078).
 */
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    /**
     * The dated rate this row owns, under the name §12 gives it — the
     * name it had as a column, so the trail and the screens go on using
     * the word the specification uses.
     */
    public const COMMISSION_RATE = 'commission_rate';

    protected $fillable = [
        'user_id',
        'name',
        'job_title',
        'started_on',
        'ended_on',
        'salary',
        'is_sales',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_on' => 'date',
            'ended_on' => 'date',
            'salary' => 'decimal:2',
            'is_sales' => 'boolean',
        ];
    }

    protected static function newFactory(): EmployeeFactory
    {
        return EmployeeFactory::new();
    }

    /**
     * The account this person signs in with, if they have one.
     *
     * Most employees do not: the system is used by the people who record
     * and read the figures, and everybody else is paid by it without ever
     * opening it.
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Every team this person has been on, newest move first.
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeDepartment::class)
            ->orderByDesc('from_date')
            ->orderByDesc('id');
    }

    /**
     * The employee this account belongs to, if any.
     *
     * The step from P12.6's column to this phase's row: client →
     * `sales_user_id` → employee. Null is an answer and not a failure —
     * see the note on the class.
     */
    public static function forSalesUser(User|int|null $user): ?self
    {
        $id = $user instanceof User ? $user->getKey() : $user;

        return $id === null ? null : static::query()->where('user_id', $id)->first();
    }

    /**
     * The move that was in force on that date.
     *
     * Reads the loaded history when the caller has already fetched it, so
     * a screen drawing twenty employees with their departments does not
     * ask twenty times.
     */
    public function assignmentOn(DateTimeInterface|string|null $date = null): ?EmployeeDepartment
    {
        $day = self::day($date);

        // The relation declares its own order, newest move first, so the
        // first row that is not in the future is the one in force.
        if ($this->relationLoaded('assignments')) {
            return $this->assignments
                ->first(fn (EmployeeDepartment $move) => $move->from_date->toDateString() <= $day);
        }

        return $this->assignments()->whereDate('from_date', '<=', $day)->first();
    }

    /**
     * The team this person was on that day.
     */
    public function departmentOn(DateTimeInterface|string|null $date = null): ?Department
    {
        return $this->assignmentOn($date)?->department;
    }

    /**
     * Everybody's department on one date, in one query.
     *
     * What the reports read: P14.1 files each salary expense under the
     * department of its employee *in that month*, and asking per employee
     * would be one query per line of the sheet. The last row wins because
     * the rows arrive in the order they happened, which is the same rule
     * assignmentOn() applies to one person.
     *
     * @return array<int, int> employee id => department id
     */
    public static function departmentIdsOn(DateTimeInterface|string|null $date = null): array
    {
        $moves = EmployeeDepartment::query()
            ->whereDate('from_date', '<=', self::day($date))
            ->chronological()
            ->get(['employee_id', 'department_id']);

        $departments = [];

        foreach ($moves as $move) {
            $departments[$move->employee_id] = $move->department_id;
        }

        return $departments;
    }

    /**
     * What this person earns on the income they collect, on a given day.
     *
     * Null is nobody's rate rather than zero per cent — the two read the
     * same on a payslip and not in a report, which is why the column it
     * replaced was nullable too. A salesperson whose rate was cleared has
     * a line saying so from the day it was cleared, and the months before
     * it keep theirs.
     */
    public function commissionRateOn(DateTimeInterface|string|null $date = null): ?string
    {
        return Timeline::rateOn(self::COMMISSION_RATE, $this, $date);
    }

    /**
     * Everybody's rate on one day, in one query — what a monthly
     * commission report asks for (P14.2), the same reading as
     * departmentIdsOn().
     *
     * @param  list<int>  $ids
     * @return array<int, string> employee id => rate, nobody's rate left out
     */
    public static function commissionRatesOn(array $ids, DateTimeInterface|string|null $date = null): array
    {
        return array_filter(Timeline::ratesOn(
            self::COMMISSION_RATE,
            'employee',
            $ids,
            $date,
        ), fn (?string $rate) => $rate !== null);
    }

    /**
     * Whether this person was being paid on that date.
     */
    public function isEmployedOn(DateTimeInterface|string|null $date = null): bool
    {
        $day = self::day($date);

        return $this->started_on->toDateString() <= $day
            && ($this->ended_on === null || $this->ended_on->toDateString() >= $day);
    }

    /**
     * Whether they have left. A date in the future is still a leaver:
     * somebody who has handed in their notice is not a surprise to the
     * screen that shows it.
     */
    public function hasLeft(): bool
    {
        return $this->ended_on !== null;
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('name');
    }

    /**
     * The people on the payroll on that date.
     */
    public function scopeEmployedOn(Builder $query, DateTimeInterface|string|null $date = null): Builder
    {
        $day = self::day($date);

        return $query
            ->whereDate('started_on', '<=', $day)
            ->where(fn (Builder $query) => $query
                ->whereNull('ended_on')
                ->orWhereDate('ended_on', '>=', $day)
            );
    }

    public function scopeLeft(Builder $query): Builder
    {
        return $query->whereNotNull('ended_on');
    }

    public function scopeSales(Builder $query): Builder
    {
        return $query->where('is_sales', true);
    }

    /**
     * Employees whose name or job holds these words.
     */
    public function scopeMatching(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';

        return $query->where(fn (Builder $query) => $query
            ->where('name', 'like', $like)
            ->orWhere('job_title', 'like', $like)
        );
    }

    /**
     * A date as the columns keep it: a plain day with no time on it.
     */
    public static function day(DateTimeInterface|string|null $date = null): string
    {
        return Carbon::parse($date ?: now())->toDateString();
    }
}
