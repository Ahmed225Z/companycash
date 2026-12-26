<?php

namespace App\Domain\Expenses\Models;

use App\Domain\Approvals\Concerns\HasApproval;
use App\Domain\Approvals\Contracts\Approvable;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\SystemSource;
use App\Domain\Expenses\Observers\ExpenseObserver;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Treasury\Models\Account;
use App\Models\User;
use Database\Factories\ExpenseFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One payment, filed under one category.
 *
 * Every statistic in the system groups by spent_at — the day the money
 * actually left — never by created_at.
 */
#[ObservedBy(ExpenseObserver::class)]
class Expense extends Model implements Approvable
{
    /** @use HasFactory<ExpenseFactory> */
    use HasApproval, HasFactory, SoftDeletes;

    /**
     * Where a receipt is kept.
     *
     * The private disk, whose root is storage/app/private: an invoice with
     * a supplier's bank details on it has no business sitting under a URL
     * anybody can guess. It is named here, on the thing the file belongs
     * to, because the form is not the only part of the system that has to
     * know — the controller serves from it and a purge erases from it.
     */
    public const ATTACHMENT_DISK = 'local';

    public const ATTACHMENT_DIRECTORY = 'expense-attachments';

    protected $fillable = [
        'expense_category_id',
        'department_id',
        'account_id',
        'title',
        'amount',
        'currency',
        'spent_at',
        'is_capital_funded',
        'system_source',
        'reference',
        'beneficiary',
        'employee_id',
        'advance_month',
        'payroll_line_id',
        'recurring_template_id',
        'notes',
        'attachment_path',
        'is_imported',
        'import_batch_id',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'is_capital_funded' => 'boolean',
            'is_imported' => 'boolean',
            'advance_month' => 'date:Y-m-d',
            'system_source' => SystemSource::class,
        ];
    }

    protected static function newFactory(): ExpenseFactory
    {
        return ExpenseFactory::new();
    }

    /**
     * Stored as a plain Y-m-d string and read back as a date.
     *
     * The default date cast writes "2026-10-31 00:00:00", which MySQL
     * truncates to a DATE but SQLite keeps verbatim — and a stored
     * timestamp falls outside a BETWEEN that ends on its own day. Writing
     * the date ourselves keeps every period query honest on both drivers.
     */
    protected function spentAt(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : Carbon::parse($value)->startOfDay(),
            set: fn (DateTimeInterface|string|null $value) => $value === null
                ? null
                : Carbon::parse($value)->toDateString(),
        );
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /**
     * The team this money was spent for.
     *
     * Never null. The category it is filed under suggests a department
     * and CreateExpense fills it in, so the profit per department in
     * P14.4 reads every expense there is rather than most of them.
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Where the money came out of.
     *
     * Never null, which is what makes a balance per account a sum rather
     * than a sum plus a caveat: an expense that names no account is money
     * that left the company from nowhere. The payment method this
     * replaced was a word on the row; this is a row the figures point at
     * (D-077).
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public static function approvalSetting(): string
    {
        return 'expense_approval_required_above';
    }

    public function approvalAmount(): string
    {
        return (string) $this->amount;
    }

    public function approvalDate(): DateTimeInterface
    {
        return $this->spent_at ?? today();
    }

    /**
     * A debt written off and a payroll run are approved as what they are,
     * on their own screens, and not a second time as an expense.
     */
    public function approvedElsewhere(): bool
    {
        return in_array($this->system_source, [SystemSource::BadDebt, SystemSource::Payroll], true);
    }

    /**
     * Whether another screen owns this row, so it is not edited here.
     *
     * A recurring expense is not one: it was raised as a draft for
     * somebody to confirm or correct (§3-8). An advance the payroll has
     * taken is, although a person recorded it — changing it now would
     * change a salary that has been paid.
     */
    public function isSystemOwned(): bool
    {
        return $this->approvedElsewhere() || $this->payroll_line_id !== null;
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeBetween(Builder $query, DateTimeInterface|string $from, DateTimeInterface|string $to): Builder
    {
        return $query->whereBetween('spent_at', [
            $from instanceof DateTimeInterface ? $from->format('Y-m-d') : $from,
            $to instanceof DateTimeInterface ? $to->format('Y-m-d') : $to,
        ]);
    }

    /**
     * Spending filed directly under one category.
     */
    /**
     * The expenses of a period, either end of which may be open.
     */
    public function scopeWithin(Builder $query, DateRange $range): Builder
    {
        return $query
            ->when($range->start !== null, fn (Builder $query) => $query->where('spent_at', '>=', $range->start->toDateString()))
            ->when($range->end !== null, fn (Builder $query) => $query->where('spent_at', '<=', $range->end->toDateString()));
    }

    public function scopeForCategory(Builder $query, ExpenseCategory|int $category): Builder
    {
        return $query->where(
            'expense_category_id',
            $category instanceof ExpenseCategory ? $category->getKey() : $category
        );
    }

    /**
     * Spending under a category and everything beneath it — what the
     * dashboard shows by default.
     */
    public function scopeForCategoryTree(Builder $query, ExpenseCategory|int $category): Builder
    {
        return $query->whereIn(
            'expense_category_id',
            ExpenseCategory::query()->select('id')->inBranchOf($category)
        );
    }

    /**
     * Spending read for one team, whatever it was filed under.
     */
    public function scopeForDepartment(Builder $query, Department|int $department): Builder
    {
        return $query->where(
            'department_id',
            $department instanceof Department ? $department->getKey() : $department
        );
    }

    /**
     * Spending paid out of one account, whatever it was filed under.
     */
    public function scopeForAccount(Builder $query, Account|int $account): Builder
    {
        return $query->where(
            'account_id',
            $account instanceof Account ? $account->getKey() : $account
        );
    }

    public function scopeToday(Builder $query): Builder
    {
        return $query->whereDate('spent_at', today());
    }

    public function scopeThisMonth(Builder $query): Builder
    {
        return $query->between(today()->startOfMonth(), today()->endOfMonth());
    }

    public function scopeForBeneficiary(Builder $query, string $beneficiary): Builder
    {
        return $query->where('beneficiary', $beneficiary);
    }
}
