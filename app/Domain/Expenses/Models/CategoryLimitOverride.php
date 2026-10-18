<?php

namespace App\Domain\Expenses\Models;

use Database\Factories\CategoryLimitOverrideFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Different limits for one stretch of time — a larger electricity budget
 * over the summer, a temporary ceiling on advances.
 *
 * While an override is in force its figures stand in for the category's
 * own. It does not change how spending is measured: a monthly category is
 * still read month by month.
 */
class CategoryLimitOverride extends Model
{
    /** @use HasFactory<CategoryLimitOverrideFactory> */
    use HasFactory;

    protected $fillable = [
        'expense_category_id',
        'period_start',
        'period_end',
        'min_limit',
        'max_limit',
        'reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'min_limit' => 'decimal:2',
            'max_limit' => 'decimal:2',
        ];
    }

    protected static function newFactory(): CategoryLimitOverrideFactory
    {
        return CategoryLimitOverrideFactory::new();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /**
     * Overrides covering the given day.
     */
    public function scopeInForce(Builder $query, DateTimeInterface|string $on): Builder
    {
        $date = $on instanceof DateTimeInterface ? $on->format('Y-m-d') : $on;

        return $query->whereDate('period_start', '<=', $date)
            ->whereDate('period_end', '>=', $date);
    }

    /**
     * Overrides whose window touches the given one at any point.
     */
    public function scopeOverlapping(Builder $query, DateTimeInterface|string $start, DateTimeInterface|string $end): Builder
    {
        $start = $start instanceof DateTimeInterface ? $start->format('Y-m-d') : $start;
        $end = $end instanceof DateTimeInterface ? $end->format('Y-m-d') : $end;

        return $query->whereDate('period_start', '<=', $end)
            ->whereDate('period_end', '>=', $start);
    }
}
