<?php

namespace App\Domain\Organization\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an employee's department history: this team, from this day.
 *
 * A move and not a membership. What makes it a history rather than a
 * setting is that nothing here is ever rewritten when somebody is
 * transferred — a transfer is a new row, and the old row keeps answering
 * for the months it covers, which is the acceptance criterion of P12.7.
 *
 * It carries no "to" date on purpose. The end of one assignment is the
 * beginning of the next, and storing both would be storing the same fact
 * twice: the day two rows disagreed, no report could say which of them
 * was right. The last row is open-ended, and the employee's own
 * `ended_on` is where their history stops.
 */
class EmployeeDepartment extends Model
{
    protected $fillable = [
        'employee_id',
        'department_id',
        'from_date',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_date' => 'date',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * The history as it is read: newest move first.
     */
    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('from_date')->orderByDesc('id');
    }

    /**
     * The history in the order it happened.
     */
    public function scopeChronological(Builder $query): Builder
    {
        return $query->orderBy('from_date')->orderBy('id');
    }
}
