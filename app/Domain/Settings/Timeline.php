<?php

namespace App\Domain\Settings;

use App\Domain\Settings\Models\SettingLine;
use App\Support\Memo;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * The one place that answers "what was this rate on that day?".
 *
 * §2's seventh principle asks for two things at once: the rates are
 * edited rather than written in the code, and they have a date of effect
 * "so the old calculations do not change". The first half is the settings
 * screen. This is the second, and it is one class for the same reason
 * Department::forCategory is one class (P12.3): the question is asked by
 * the income engine (P12.9), the commission report (P14.2), the payroll
 * sheet (P14.1) and the screens that edit the figures — and an answer
 * that differs between two of them is a figure nobody can defend.
 *
 * The reading itself is one sentence: the last line that had started on
 * or before the date. Not the newest line — a movement entered for March
 * is taxed at March's rate however many times the rate has moved since,
 * which is §15-4 exactly.
 *
 * Two kinds of owner, one table. A company-wide setting has no owner and
 * stores the empty subject; a rate that belongs to a row names it by the
 * morph name the trail already uses. The company's lines are few and read
 * on nearly every page, so they are held in one cached map and resolved
 * in PHP; a row's rate is read per row, or per report in one query by
 * valuesOn(). Both go through resolve() rather than having a reading
 * each.
 *
 * A stored null is a value and not an absence: a commission cleared from
 * today means this person has no rate from today, and the default must
 * not answer in its place. So resolve() hands back the line it found and
 * the caller decides what no line at all means.
 */
class Timeline
{
    /** Where the company's own lines are kept between requests. */
    public const CACHE_KEY = 'settings.history';

    /**
     * The rates that belong to a row rather than to the company.
     *
     * Both arrived as plain columns with a note saying this phase would
     * take them (P12.6, P12.7), and both are read the same way as the
     * company's own figures: by the date of the movement. The list is
     * here and not on the two models because it is what the writer has to
     * check a key against — a rate stored under a name nothing reads
     * would be a figure nobody could find again. P14 adds to it.
     *
     * @var list<string>
     */
    public const RATES = [
        // A service's tax on its revenue (§6-أ, D-078).
        'tax_on_revenue_rate',
        // What a salesperson earns on the income they collect (§9).
        'commission_rate',
    ];

    /**
     * What may be stored as one of those rates: a percentage, or nobody's
     * rate at all.
     *
     * @var list<mixed>
     */
    public const RATE_RULES = ['nullable', 'numeric', 'min:0', 'max:100'];

    /**
     * The value in force on a day, or the caller's fallback where no line
     * had started yet.
     */
    public static function valueOn(
        string $key,
        ?Model $subject = null,
        DateTimeInterface|string|null $on = null,
        mixed $default = null,
    ): mixed {
        $line = static::resolve($key, $subject, $on);

        return $line === null ? $default : $line['value'];
    }

    /**
     * The same reading, as a rate: two decimals, or the fallback.
     *
     * Every rate in this system travels as a string — §13 keeps money in
     * decimal columns and P12.9 multiplies with bcmath — so this never
     * hands back a float for somebody to round twice.
     */
    public static function rateOn(
        string $key,
        ?Model $subject = null,
        DateTimeInterface|string|null $on = null,
        ?string $default = null,
    ): ?string {
        $line = static::resolve($key, $subject, $on);

        if ($line === null) {
            return $default === null ? null : static::asRate($default);
        }

        return $line['value'] === null ? null : static::asRate($line['value']);
    }

    /**
     * The day a value started being the answer, where one has.
     */
    public static function startOf(string $key, ?Model $subject = null, DateTimeInterface|string|null $on = null): ?string
    {
        return static::resolve($key, $subject, $on)['from'] ?? null;
    }

    /**
     * Whether anybody has set this at all, as of a day.
     */
    public static function isSet(string $key, ?Model $subject = null, DateTimeInterface|string|null $on = null): bool
    {
        return static::resolve($key, $subject, $on) !== null;
    }

    /**
     * One rate for many owners in one query — the shape a report needs.
     *
     * P14.1 asks every employee's commission for the same month and
     * P14.4 asks every service's tax for the same year; asking row by row
     * would be the query per line this method exists to avoid, the same
     * reading as Employee::departmentIdsOn (D-079).
     *
     * @param  list<int>  $ids
     * @return array<int, mixed> owner id => value in force, owners with no line left out
     */
    public static function valuesOn(
        string $key,
        string $subjectType,
        array $ids,
        DateTimeInterface|string|null $on = null,
    ): array {
        return array_map(
            fn (array $line) => $line['value'],
            static::linesOn($key, $subjectType, $ids, $on),
        );
    }

    /**
     * The same query, with the day each value started on it — what a
     * screen needs, because a rate on its own does not say since when.
     *
     * @param  list<int>  $ids
     * @return array<int, array{value: mixed, from: string}>
     */
    public static function linesOn(
        string $key,
        string $subjectType,
        array $ids,
        DateTimeInterface|string|null $on = null,
    ): array {
        if ($ids === []) {
            return [];
        }

        return SettingLine::query()
            ->where('key', $key)
            ->where('subject_type', $subjectType)
            ->whereIn('subject_id', $ids)
            ->inForce($on)
            ->get()
            // Newest first from the scope, so the first line seen for an
            // owner is the one in force and the rest are its past.
            ->unique('subject_id')
            ->mapWithKeys(fn (SettingLine $line) => [$line->subject_id => [
                'value' => $line->value,
                'from' => $line->effective_from->toDateString(),
            ]])
            ->all();
    }

    /**
     * The same, as rates.
     *
     * @param  list<int>  $ids
     * @return array<int, string|null>
     */
    public static function ratesOn(
        string $key,
        string $subjectType,
        array $ids,
        DateTimeInterface|string|null $on = null,
    ): array {
        return array_map(
            fn (mixed $value) => $value === null ? null : static::asRate($value),
            static::valuesOn($key, $subjectType, $ids, $on),
        );
    }

    /**
     * The whole timeline of one setting, newest first — what the screen
     * shows and what a correction is made against.
     *
     * @return Collection<int, SettingLine>
     */
    public static function lines(string $key, ?Model $subject = null): Collection
    {
        return SettingLine::query()
            ->where('key', $key)
            ->ownedBy($subject)
            ->newestFirst()
            ->get();
    }

    /**
     * Every line there is for one owner, by key — so a screen can show a
     * row's rates without a query each.
     *
     * @return Collection<int, SettingLine>
     */
    public static function allFor(?Model $subject): Collection
    {
        return SettingLine::query()
            ->ownedBy($subject)
            ->newestFirst()
            ->get();
    }

    /**
     * Forget the cached map of the company's lines.
     *
     * Called by the actions that write one. The rates that belong to a
     * row are not cached: they are read about a particular row, which the
     * map would have to hold all of to be any use.
     */
    public static function flush(): void
    {
        Memo::forget(self::CACHE_KEY);

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * The line in force, as the value and the day it started.
     *
     * @return array{value: mixed, from: string}|null
     */
    protected static function resolve(string $key, ?Model $subject, DateTimeInterface|string|null $on): ?array
    {
        $day = SettingLine::day($on);

        if ($subject !== null) {
            $line = SettingLine::query()
                ->where('key', $key)
                ->ownedBy($subject)
                ->inForce($day)
                ->first();

            return $line === null
                ? null
                : ['value' => $line->value, 'from' => $line->effective_from->toDateString()];
        }

        foreach (static::company()[$key] ?? [] as $line) {
            // Newest first, so the first one that has started is the
            // answer and everything after it is its past.
            if ($line['from'] <= $day) {
                return $line;
            }
        }

        return null;
    }

    /**
     * Every company-wide line, by key, newest first.
     *
     * Held the way the settings map itself is (D-070): the figures on
     * this list are asked for by the limits, the dashboard and every
     * income figure, so reading the table once per request — and once per
     * cache lifetime — is the difference between one query and hundreds.
     *
     * @return array<string, list<array{value: mixed, from: string}>>
     */
    protected static function company(): array
    {
        return Memo::once(self::CACHE_KEY, fn () => Cache::rememberForever(
            self::CACHE_KEY,
            fn () => SettingLine::query()
                ->ownedBy(null)
                ->newestFirst()
                ->get()
                ->groupBy('key')
                ->map(fn (Collection $lines) => $lines
                    ->map(fn (SettingLine $line) => [
                        'value' => $line->value,
                        'from' => $line->effective_from->toDateString(),
                    ])
                    ->values()
                    ->all())
                ->all(),
        ));
    }

    /**
     * A rate as the system carries one: a string with two decimals.
     */
    protected static function asRate(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
