<?php

namespace App\Domain\Settings\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;

/**
 * One line of a setting's history: this value, from this day.
 *
 * A setting in this system is not a value but a timeline, and this is one
 * point on it (§2 principle 7). Nothing reads a line directly — the
 * reading is Timeline's, because "which value was in force on the day of
 * this movement?" has to give the same answer wherever it is asked.
 *
 * `subject_type` and `subject_id` say whose value it is: empty and zero
 * for the company's own settings, and the morph name of a row for the two
 * rates that belong to one — a service's tax on revenue and a
 * salesperson's commission. Stored rather than nullable so the unique
 * index can see a second entry for the same day as the correction it is
 * (see the migration).
 *
 * The value is JSON in and JSON out, exactly as the settings table keeps
 * it, so an integer comes back an integer and a rate comes back the
 * string of two decimals that bcmath will read in P12.9.
 */
class SettingLine extends Model
{
    protected $table = 'settings_history';

    /** How a line with no owner stores "the company's own". */
    public const EVERYBODY = '';

    protected $fillable = [
        'key',
        'subject_type',
        'subject_id',
        'value',
        'effective_from',
    ];

    protected $attributes = [
        'subject_type' => self::EVERYBODY,
        'subject_id' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'subject_id' => 'integer',
        ];
    }

    /**
     * The stored value, as whatever kind of thing it was stored as.
     */
    protected function value(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : json_decode($value, true),
            set: fn (mixed $value) => ['value' => json_encode($value, JSON_UNESCAPED_UNICODE)],
        );
    }

    /**
     * Lines about one owner: a row, or the company itself when none is
     * named.
     */
    public function scopeOwnedBy(Builder $query, ?Model $subject): Builder
    {
        return $query
            ->where('subject_type', static::typeOf($subject))
            ->where('subject_id', $subject === null ? 0 : (int) $subject->getKey());
    }

    /**
     * Lines that had already started on a day, newest first — so the
     * first row is the one in force.
     */
    public function scopeInForce(Builder $query, DateTimeInterface|string|null $on = null): Builder
    {
        return $query
            ->whereDate('effective_from', '<=', static::day($on))
            ->orderByDesc('effective_from')
            ->orderByDesc('id');
    }

    /**
     * The whole timeline, newest first, which is how it is read on screen.
     */
    public function scopeNewestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('effective_from')->orderByDesc('id');
    }

    /**
     * The morph name of an owner, as the trail writes it.
     */
    public static function typeOf(?Model $subject): string
    {
        if ($subject === null) {
            return self::EVERYBODY;
        }

        $alias = array_search($subject::class, Relation::morphMap() ?: [], true);

        return $alias === false ? $subject::class : $alias;
    }

    /**
     * A day with no time on it, the way the column and the unique index
     * hold it.
     */
    public static function day(DateTimeInterface|string|null $date = null): string
    {
        return Carbon::parse($date ?: now())->toDateString();
    }
}
