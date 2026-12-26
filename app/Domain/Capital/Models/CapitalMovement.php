<?php

namespace App\Domain\Capital\Models;

use App\Domain\Capital\Enums\CapitalType;
use App\Domain\Organization\Models\Department;
use App\Domain\Treasury\Models\Account;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money the owners put in or took out, and the assets bought and sold.
 *
 * @property CapitalType $type
 */
class CapitalMovement extends Model
{
    protected $fillable = [
        'type', 'moved_at', 'party', 'description', 'amount', 'currency', 'fx_rate', 'amount_egp',
        'department_id', 'account_id', 'is_imported', 'import_batch_id', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => CapitalType::class,
            'moved_at' => 'date:Y-m-d',
            'amount' => 'decimal:2',
            'fx_rate' => 'decimal:4',
            'amount_egp' => 'decimal:2',
            'is_imported' => 'boolean',
        ];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUntil(Builder $query, ?string $day): Builder
    {
        return $day === null ? $query : $query->whereDate('moved_at', '<=', $day);
    }
}
