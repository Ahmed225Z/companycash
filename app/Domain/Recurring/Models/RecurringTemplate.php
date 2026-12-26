<?php

namespace App\Domain\Recurring\Models;

use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Recurring\Enums\Frequency;
use App\Domain\Recurring\Enums\RecurringKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something that comes round again: the rent, or a client's package.
 *
 * @property RecurringKind $kind
 * @property Frequency $frequency
 */
class RecurringTemplate extends Model
{
    protected $fillable = [
        'kind', 'frequency', 'title', 'amount', 'currency', 'expense_category_id', 'department_id',
        'account_id', 'beneficiary', 'client_id', 'service_id', 'starts_on', 'next_on', 'ends_on',
        'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'kind' => RecurringKind::class,
            'frequency' => Frequency::class,
            'amount' => 'decimal:2',
            'starts_on' => 'date:Y-m-d',
            'next_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<ExpenseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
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

    /**
     * The date after next_on, counted from the day the template began: a
     * rent due on the 31st is due on the 28th in February and on the 31st
     * again in March.
     */
    public function following(): Carbon
    {
        $months = ($this->next_on->year - $this->starts_on->year) * 12
            + $this->next_on->month - $this->starts_on->month
            + $this->frequency->months();

        return $this->starts_on->copy()->addMonthsNoOverflow($months);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeDue(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereDate('next_on', '<=', today()->toDateString())
            ->where(fn (Builder $query) => $query
                ->whereNull('ends_on')
                ->orWhereColumn('next_on', '<=', 'ends_on'));
    }
}
