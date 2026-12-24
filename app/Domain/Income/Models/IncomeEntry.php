<?php

namespace App\Domain\Income\Models;

use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Income\Enums\IncomeStatus;
use App\Domain\Organization\Models\Employee;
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
class IncomeEntry extends Model
{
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
        'status',
        'is_imported',
        'import_ref',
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
            'status' => IncomeStatus::class,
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
     * The movements that have reached the reports (§7).
     *
     * The sentence every report is written with: one that forgot it
     * would be a report counting money nobody approved (§15-5).
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', IncomeStatus::Approved->value);
    }

    /**
     * The movements waiting for the manager, in no figure until then.
     */
    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where('status', IncomeStatus::Draft->value);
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

    /**
     * How many movements this client has behind them.
     *
     * The trash included: a deleted collection still points at its
     * client, and it can be restored onto it (P12.10).
     */
    public static function countForClient(Client|int $client): int
    {
        return static::withTrashed()
            ->where('client_id', $client instanceof Client ? $client->getKey() : $client)
            ->count();
    }

    /**
     * How many movements were sold under this service.
     */
    public static function countForService(Service|int $service): int
    {
        return static::withTrashed()
            ->where('service_id', $service instanceof Service ? $service->getKey() : $service)
            ->count();
    }
}
