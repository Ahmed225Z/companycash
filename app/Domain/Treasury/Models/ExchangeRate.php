<?php

namespace App\Domain\Treasury\Models;

use App\Support\Format;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What a currency was worth in pounds on a day.
 *
 * §5 asks for the currency, the rate and the date, and the sentence next
 * to them says what this is for: "the rate is typed into the movement by
 * hand, with the last recorded rate offered". So this table never decides
 * a figure. §2's sixth principle is that a movement stores the rate of
 * its own day and that stored rate never changes — this is the record the
 * form reads to *suggest* a number, and the movement keeps its own copy
 * of whatever the person actually typed.
 *
 * `latestFor()` is that suggestion. It is the last rate on or before the
 * day being recorded rather than simply the newest row: a movement being
 * entered for last month should be offered last month's dollar, not
 * today's.
 *
 * The currencies themselves are not rows here. The system already knows
 * which ones it has a name for — Settings::currencies(), read out of the
 * language files — because a currency is a name in two languages and not
 * a record somebody maintains (D-078).
 */
class ExchangeRate extends Model
{
    protected $fillable = [
        'currency',
        'rate',
        'rate_date',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate_date' => 'date',
            'rate' => 'decimal:4',
        ];
    }

    /**
     * The currencies a rate may be recorded for: the named ones, minus
     * the one everything is already counted in.
     *
     * @return array<string, string>
     */
    public static function currencies(): array
    {
        $options = Format::currencyOptions();

        unset($options[self::base()]);

        return $options;
    }

    /**
     * The currency every figure in the system is read in (§2 principle 6).
     */
    public static function base(): string
    {
        return (string) Settings::get('default_currency');
    }

    /**
     * The rate to offer for this currency on this day: the last one
     * recorded on or before it, or null if none ever was.
     */
    public static function latestFor(string $currency, ?string $on = null): ?self
    {
        return static::query()
            ->where('currency', $currency)
            ->when($on !== null, fn (Builder $query) => $query->whereDate('rate_date', '<=', $on))
            ->orderByDesc('rate_date')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * The newest rate for each currency, the way the card lists them.
     *
     * @return Collection<int, self>
     */
    public static function newestPerCurrency(): Collection
    {
        return static::query()
            ->orderByDesc('rate_date')
            ->orderByDesc('id')
            ->get()
            ->unique('currency')
            ->values();
    }

    public function scopeRecent(Builder $query): Builder
    {
        return $query->orderByDesc('rate_date')->orderByDesc('id');
    }

    /**
     * The day this rate is for, as the forms and the unique index write
     * it: a plain date with no time on it.
     */
    public static function day(string|Carbon|null $date): string
    {
        return Carbon::parse($date ?: now())->toDateString();
    }
}
