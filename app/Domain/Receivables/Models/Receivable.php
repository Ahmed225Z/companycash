<?php

namespace App\Domain\Receivables\Models;

use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Receivables\Enums\ReceivableStatus;
use App\Support\Format;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What a client agreed to pay and has not paid yet (§7).
 *
 * Never income: principle 5 counts the money in the month it arrives, so
 * this is a promise on a screen of its own until a collection names it.
 *
 * @property ReceivableStatus $status
 */
class Receivable extends Model
{
    protected $fillable = [
        'client_id', 'service_id', 'description', 'due_at', 'amount', 'currency', 'fx_rate', 'amount_egp',
        'paid_egp', 'status', 'bad_debt_expense_id', 'written_off_at', 'recurring_template_id',
        'is_imported', 'import_batch_id', 'created_by', 'updated_by',
    ];

    protected $attributes = ['paid_egp' => '0.00', 'status' => 'open'];

    protected function casts(): array
    {
        return [
            'due_at' => 'date:Y-m-d',
            'written_off_at' => 'date:Y-m-d',
            'amount' => 'decimal:2',
            'fx_rate' => 'decimal:4',
            'amount_egp' => 'decimal:2',
            'paid_egp' => 'decimal:2',
            'status' => ReceivableStatus::class,
            'is_imported' => 'boolean',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return HasMany<IncomeEntry, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(IncomeEntry::class);
    }

    /** @return BelongsTo<Expense, $this> */
    public function badDebt(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'bad_debt_expense_id');
    }

    public function remaining(): string
    {
        return Money::max(Money::subtract($this->amount_egp, $this->paid_egp), 0);
    }

    /**
     * Days past its due date, or 0 while it is not due yet.
     */
    public function daysLate(?string $on = null): int
    {
        return max(0, (int) $this->due_at->diffInDays(Carbon::parse($on ?? today())->startOfDay(), false));
    }

    public function isOverdue(int $days): bool
    {
        return $this->daysLate() > $days;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', ReceivableStatus::Open->value);
    }

    /**
     * The choices on the income form: this client's open ones.
     *
     * @return array<int, string>
     */
    public static function optionsFor(int|string|null $client, int|string|null $keep = null): array
    {
        if (blank($client)) {
            return [];
        }

        return static::query()
            ->where('client_id', $client)
            ->where(fn (Builder $query) => $query
                // A written-off debt stays on the list: §7 says a client
                // may still pay one, and that payment names it.
                ->whereIn('status', [ReceivableStatus::Open->value, ReceivableStatus::BadDebt->value])
                ->when(filled($keep), fn (Builder $query) => $query->orWhere('id', $keep)))
            ->orderBy('due_at')
            ->get()
            ->mapWithKeys(fn (self $receivable) => [$receivable->getKey() => __('receivables.option', [
                'description' => $receivable->description,
                'remaining' => money($receivable->remaining()),
                'date' => Format::date($receivable->due_at),
            ])])
            ->all();
    }
}
