<?php

namespace App\Domain\Income\Models;

use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Treasury\Models\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One cost that belongs to a client, inside the collection it belongs to.
 *
 * §2's first principle decides what is a row here and what is an expense:
 * "does this cost belong to a particular client?" — yes puts it here, no
 * puts it in `expenses` under a category and a department. And principle
 * 3 decides what happens next: it is deducted once, from the income, and
 * it appears in the expense reports only under "client costs — for
 * reading only" (P12.12), never in the company's own total.
 *
 * `multiplier_applied` is the column that makes §6-أ auditable after the
 * fact. The factor is stored and not inferred, so a line from March reads
 * as 1.1742 while this year's read as whatever the rates have become —
 * which is a rate that moved, and not a figure that broke.
 */
class IncomeDirectCost extends Model
{
    protected $fillable = [
        'income_entry_id',
        'cost_type_id',
        'amount',
        'currency',
        'fx_rate',
        'amount_egp',
        'multiplier_applied',
        'cost_egp',
        'account_id',
        'vendor',
        'note',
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
            'multiplier_applied' => 'decimal:4',
            'cost_egp' => 'decimal:2',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(IncomeEntry::class, 'income_entry_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DirectCostType::class, 'cost_type_id');
    }

    /**
     * The account this went out of (§6): the line reduces its balance and
     * never touches the company's expenses.
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * How many cost lines are filed under this kind.
     *
     * The count DeleteCostType refuses on. Here beside the rows it asks
     * about, for the same reason IncomeEntry keeps its two.
     */
    public static function countForType(DirectCostType|int $type): int
    {
        return static::query()
            ->where('cost_type_id', $type instanceof DirectCostType ? $type->getKey() : $type)
            ->count();
    }
}
