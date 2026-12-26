<?php

namespace App\Domain\Income\Models;

use App\Domain\Approvals\Concerns\HasApproval;
use App\Domain\Approvals\Contracts\Approvable;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Organization\Models\Employee;
use App\Domain\Receivables\Models\Receivable;
use App\Domain\Receivables\Services\ReceivableLedger;
use App\Domain\Treasury\Models\Account;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One collection: a client paid for a service, on a day, into an account.
 *
 * The mirror of Expense, and read the same way — every figure on the
 * income side groups by `collected_at`, the day the money actually
 * arrived, and never by `created_at`. That is §2's fifth principle, the
 * cash basis: an amount agreed and not yet paid is a receivable (§7), and
 * it becomes income on the day it is collected and not before.
 *
 * The four computed figures on the row are not a cache. §2's second
 * principle says the system computes and stores them, and §15-4 says why:
 * the rate that produced them has a date of effect, so a figure filed in
 * March has to stay March's figure however often the rate moves
 * afterwards. App\Domain\Income\Services\NetCalculator is the only thing
 * that works them out and RecordIncome is the only thing that writes
 * them.
 *
 * The three questions this class answers for everybody else are the
 * counts at the bottom. A client, a service or a kind of cost with
 * movements behind it may not be deleted — §10 reads years back, and the
 * row the figures are grouped along cannot be the row that disappears.
 * They are here rather than in the three actions that refuse, so that
 * "does anything point at this?" has one answer and not three.
 *
 * @property-read Carbon|null $collected_at
 */
class IncomeEntry extends Model implements Approvable
{
    use HasApproval;

    /*
     * A deleted collection goes to the trash, like an expense (P12.10):
     * out of every total the moment it is deleted, back in the moment it
     * is restored, and gone for good only when the manager says so.
     */
    use SoftDeletes;

    /** Where an invoice or a transfer receipt is kept: the private disk (D-022). */
    public const ATTACHMENT_DISK = 'local';

    public const ATTACHMENT_DIRECTORY = 'income-attachments';

    protected $fillable = [
        'collected_at',
        'client_id',
        'service_id',
        'description',
        'amount',
        'currency',
        'fx_rate',
        'amount_egp',
        'account_id',
        'sales_employee_id',
        'is_tax_invoice',
        'direct_cost_egp',
        'tax_egp',
        'net_egp',
        'receivable_id',
        'is_imported',
        'import_ref',
        'import_batch_id',
        'attachment_path',
        'period_locked',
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
            'fx_rate' => 'decimal:4',
            'amount_egp' => 'decimal:2',
            'direct_cost_egp' => 'decimal:2',
            'tax_egp' => 'decimal:2',
            'net_egp' => 'decimal:2',
            'is_tax_invoice' => 'boolean',
            'is_imported' => 'boolean',
            'period_locked' => 'boolean',
        ];
    }

    /**
     * Stored as a plain Y-m-d string and read back as a date, for the
     * reason Expense::spentAt gives: a stored timestamp falls outside a
     * BETWEEN that ends on its own day, and the two drivers disagree
     * about what they keep.
     */
    protected function collectedAt(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : Carbon::parse($value)->startOfDay(),
            set: fn (DateTimeInterface|string|null $value) => $value === null
                ? null
                : Carbon::parse($value)->toDateString(),
        );
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Where the money was collected — the same list the expenses are paid
     * from, which is what makes §10's balance per account one question.
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * The salesperson the commission is owed to (§9).
     *
     * An employee and not a user: the rate belongs to the payroll row
     * (P12.7), and the client's own column names the account that signs
     * in (D-078). Null is an ordinary state — a collection nobody sold.
     */
    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'sales_employee_id');
    }

    /**
     * The direct cost lines this movement's net was worked out from.
     */
    public function costs(): HasMany
    {
        return $this->hasMany(IncomeDirectCost::class);
    }

    /**
     * The receivable this collection pays, where it pays one (§7).
     *
     * @return BelongsTo<Receivable, $this>
     */
    public function receivable(): BelongsTo
    {
        return $this->belongsTo(Receivable::class);
    }

    /**
     * A receivable's balance follows its payments: recorded, approved,
     * moved to another receivable, trashed or brought back.
     */
    protected static function booted(): void
    {
        $recount = function (self $entry): void {
            foreach (array_unique(array_filter([$entry->getOriginal('receivable_id'), $entry->receivable_id])) as $id) {
                ReceivableLedger::recount((int) $id);
            }
        };

        static::saved($recount);
        static::deleted($recount);
        static::restored($recount);
    }

    public static function approvalSetting(): string
    {
        return 'approval_required_above';
    }

    /**
     * In pounds: a thousand dollars is not a small movement. The direct
     * costs are approved with it and are not asked about on their own.
     */
    public function approvalAmount(): string
    {
        return (string) $this->amount_egp;
    }

    public function approvalDate(): DateTimeInterface
    {
        return $this->collected_at;
    }

    public function approvedElsewhere(): bool
    {
        return false;
    }

    /**
     * What this employee is credited with: named on the movement, or the
     * keeper of its client where nobody was — the reading the commissions
     * are worked out with.
     */
    public function scopeSoldBy(Builder $query, Employee|int $employee): Builder
    {
        $employee = $employee instanceof Employee ? $employee : Employee::query()->findOrFail($employee);

        return $query->where(fn (Builder $query) => $query
            ->where('income_entries.sales_employee_id', $employee->getKey())
            ->when($employee->user_id !== null, fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                ->whereNull('income_entries.sales_employee_id')
                ->whereHas('client', fn (Builder $query) => $query->ownedBy($employee->user_id)))));
    }

    /**
     * The collections of a period, read the way every figure is.
     */
    public function scopeCollectedBetween(Builder $query, DateTimeInterface|string $from, DateTimeInterface|string $to): Builder
    {
        return $query->whereBetween('collected_at', [
            Carbon::parse($from)->toDateString(),
            Carbon::parse($to)->toDateString(),
        ]);
    }
}
