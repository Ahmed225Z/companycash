<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\Exceptions\LimitException;
use App\Domain\Expenses\Models\CategoryLimitOverride;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\LimitChecker;
use App\Support\ActivityLogger;
use App\Support\AnalyticsCache;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * An exceptional limit for one category over one window: Ramadan, a
 * launch, a summer of air conditioning.
 */
class SaveLimitOverride
{
    public const FIELDS = ['expense_category_id', 'period_start', 'period_end', 'min_limit', 'max_limit', 'reason'];

    public function __construct(
        private readonly LimitChecker $limits,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws LimitException
     */
    public function handle(array $attributes, ?CategoryLimitOverride $override = null): CategoryLimitOverride
    {
        $attributes = array_map(
            fn (mixed $value) => $value === '' ? null : $value,
            Arr::only($attributes, self::FIELDS),
        );

        return DB::transaction(function () use ($attributes, $override) {
            $this->limits->ensureOverrideFits(
                ExpenseCategory::findOrFail($attributes['expense_category_id']),
                $attributes['period_start'],
                $attributes['period_end'],
                isset($attributes['min_limit']) ? (float) $attributes['min_limit'] : null,
                isset($attributes['max_limit']) ? (float) $attributes['max_limit'] : null,
                $override?->getKey(),
            );

            $creating = $override === null;
            $override ??= new CategoryLimitOverride;
            $override->fill($attributes);

            $changes = $creating ? [] : $this->log->pendingChanges($override);

            $override->save();

            if ($creating) {
                $this->log->record('created', $override, $this->log->arriving($override));
            } elseif ($changes !== []) {
                $this->log->record('updated', $override, $changes);
            }

            // The banners and the dashboard are read through the cache.
            AnalyticsCache::bump();

            return $override;
        });
    }

    public function delete(CategoryLimitOverride $override): void
    {
        $departing = $this->log->departing($override);

        $override->delete();

        $this->log->record('deleted', $override, $departing);

        AnalyticsCache::bump();
    }
}
