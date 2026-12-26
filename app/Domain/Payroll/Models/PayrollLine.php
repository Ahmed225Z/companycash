<?php

namespace App\Domain\Payroll\Models;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One person in one month: what they earned and what came off it.
 */
class PayrollLine extends Model
{
    public const FIGURES = ['salary', 'bonus', 'commission', 'deduction', 'advance'];

    protected $fillable = [
        'payroll_sheet_id', 'employee_id', 'department_id',
        'salary', 'bonus', 'commission', 'deduction', 'advance', 'note', 'import_batch_id',
    ];

    protected function casts(): array
    {
        return array_fill_keys(self::FIGURES, 'decimal:2');
    }

    /** @return BelongsTo<PayrollSheet, $this> */
    public function sheet(): BelongsTo
    {
        return $this->belongsTo(PayrollSheet::class, 'payroll_sheet_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * The expenses this line raised, and the advances it settled.
     *
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * What is handed over.
     */
    public function net(): string
    {
        return Money::subtract($this->earned(), Money::add($this->deduction, $this->advance));
    }

    public function earned(): string
    {
        return Money::sum([$this->salary, $this->bonus, $this->commission]);
    }

    /**
     * The hand-over split between the salary and the commission, each of
     * which is an expense in a category of its own.
     *
     * The advance is taken off here because it was an expense the day it
     * was paid: raising the whole salary on top of it would count the
     * same money twice (principle 3).
     *
     * @return array{salary: string, commission: string}
     */
    public function postings(): array
    {
        $earned = Money::add($this->salary, $this->bonus);
        $off = Money::add($this->deduction, $this->advance);

        return [
            'salary' => Money::max(Money::subtract($earned, $off), 0),
            'commission' => Money::subtract($this->commission, Money::max(Money::subtract($off, $earned), 0)),
        ];
    }
}
