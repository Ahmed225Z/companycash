<?php

namespace App\Domain\Expenses\DTOs;

use App\Domain\Expenses\Enums\DatePreset;
use App\Support\Settings;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * A period to read spending over.
 *
 * Both ends are inclusive and both may be null, which means "everything
 * ever recorded". A range remembers the preset it came from, so asking
 * for the period before it gives last month rather than the previous
 * thirty days.
 */
final readonly class DateRange
{
    public function __construct(
        public ?Carbon $start,
        public ?Carbon $end,
        public DatePreset $preset = DatePreset::Custom,
    ) {}

    public static function custom(DateTimeInterface|string $start, DateTimeInterface|string $end): self
    {
        $start = self::day($start);
        $end = self::day($end);

        // A range handed over backwards is a slip, not a reason to return
        // nothing at all.
        return $end->lt($start)
            ? new self($end, $start)
            : new self($start, $end);
    }

    public static function unbounded(): self
    {
        return new self(null, null, DatePreset::AllTime);
    }

    /**
     * Resolve a preset against a given day, or today.
     */
    public static function preset(DatePreset $preset, DateTimeInterface|string|null $on = null): self
    {
        $on = $on === null ? today() : self::day($on);

        return match ($preset) {
            DatePreset::Today => new self($on->copy(), $on->copy(), $preset),
            DatePreset::Yesterday => new self($on->copy()->subDay(), $on->copy()->subDay(), $preset),

            DatePreset::ThisWeek => self::week($on, $preset),
            DatePreset::LastWeek => self::week($on->copy()->subWeek(), $preset),

            DatePreset::ThisMonth => new self($on->copy()->startOfMonth(), $on->copy()->endOfMonth(), $preset),
            DatePreset::LastMonth => new self(
                $on->copy()->subMonthNoOverflow()->startOfMonth(),
                $on->copy()->subMonthNoOverflow()->endOfMonth(),
                $preset,
            ),

            DatePreset::Last30Days => new self($on->copy()->subDays(29), $on->copy(), $preset),

            DatePreset::Last6Months => new self(
                $on->copy()->subMonthsNoOverflow(5)->startOfMonth(),
                $on->copy()->endOfMonth(),
                $preset,
            ),
            DatePreset::Last12Months => new self(
                $on->copy()->subMonthsNoOverflow(11)->startOfMonth(),
                $on->copy()->endOfMonth(),
                $preset,
            ),

            DatePreset::ThisYear => self::fiscalYear($on, 0, $preset),
            DatePreset::LastYear => self::fiscalYear($on, -1, $preset),

            DatePreset::AllTime => self::unbounded(),
            DatePreset::Custom => new self($on->copy()->startOfMonth(), $on->copy()->endOfMonth(), $preset),
        };
    }

    /**
     * The period a query string is asking for.
     *
     * Everything the dashboard reads passes through here, so there is one
     * answer to "what does ?period=last_month&from=…&to=… mean" rather
     * than one per widget. Three rules, and they are all about refusing to
     * trust the URL:
     *
     *  - a preset that is not one of the filters offered is not a preset,
     *    and the default takes over. ?period=all_time on a screen that
     *    never offers it is somebody trying it on;
     *  - a custom period with neither end is not a custom period;
     *  - a custom period with one end is read as open at the other, which
     *    is what "since March" means.
     *
     * What a screen offers is the screen's own business, which is why the
     * first rule takes a list. The dashboard's row of chips has room for
     * eight and that is the default; the reports screen offers every
     * period the system knows, because a yearly report read over "this
     * year" alone would be a report with one row in it (D-067). Either
     * way the rule is the same: a preset the screen does not offer is not
     * a preset.
     *
     * @param  list<DatePreset>|null  $offered
     */
    public static function fromQuery(
        ?string $preset,
        ?string $from = null,
        ?string $to = null,
        ?array $offered = null,
    ): self {
        $chosen = DatePreset::tryFrom((string) $preset);

        if ($chosen === null || ! in_array($chosen, $offered ?? DatePreset::filters(), true)) {
            $chosen = DatePreset::ThisMonth;
        }

        if ($chosen !== DatePreset::Custom) {
            return self::preset($chosen);
        }

        $start = self::parsed($from);
        $end = self::parsed($to);

        if ($start === null && $end === null) {
            return self::preset(DatePreset::ThisMonth);
        }

        if ($start !== null && $end !== null) {
            return self::custom($start, $end);
        }

        return new self($start, $end, DatePreset::Custom);
    }

    /**
     * A date from the query string, or nothing at all.
     *
     * A date that cannot be read is treated as a date that was not given,
     * because the alternative is a parse error on the way in from a URL
     * anybody can type into.
     */
    private static function parsed(?string $value): ?Carbon
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        try {
            return self::day($value);
        } catch (Throwable) {
            return null;
        }
    }

    public function isUnbounded(): bool
    {
        return $this->start === null || $this->end === null;
    }

    /**
     * Days covered, both ends included; null when unbounded.
     */
    public function days(): ?int
    {
        return $this->isUnbounded() ? null : (int) $this->start->diffInDays($this->end) + 1;
    }

    public function contains(DateTimeInterface|string $date): bool
    {
        if ($this->isUnbounded()) {
            return true;
        }

        $date = self::day($date);

        return $date->betweenIncluded($this->start, $this->end);
    }

    /**
     * The period to compare against: the matching earlier preset where
     * there is one, otherwise the same number of days immediately before.
     */
    public function previous(): ?self
    {
        if ($this->isUnbounded()) {
            return null;
        }

        $comparison = $this->preset->comparison();

        if ($comparison === null) {
            return $this->shiftedBack();
        }

        return match ($this->preset) {
            DatePreset::Today => self::preset(DatePreset::Yesterday, $this->start),
            DatePreset::ThisWeek => self::preset(DatePreset::LastWeek, $this->start),
            DatePreset::ThisMonth => self::preset(DatePreset::LastMonth, $this->start),
            DatePreset::ThisYear => self::preset(DatePreset::LastYear, $this->start),
            default => $this->shiftedBack(),
        };
    }

    /**
     * A stable string for cache keys.
     */
    public function key(): string
    {
        return $this->isUnbounded()
            ? 'all'
            : $this->start->toDateString().'_'.$this->end->toDateString();
    }

    public function label(): string
    {
        return $this->preset === DatePreset::Custom && ! $this->isUnbounded()
            ? $this->start->toDateString().' — '.$this->end->toDateString()
            : $this->preset->label();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'preset' => $this->preset->value,
            'start' => $this->start?->toDateString(),
            'end' => $this->end?->toDateString(),
        ];
    }

    /**
     * The same length of time, immediately before this range.
     */
    private function shiftedBack(): self
    {
        $length = $this->days() ?? 0;

        return new self(
            $this->start->copy()->subDays($length),
            $this->start->copy()->subDay(),
            DatePreset::Custom,
        );
    }

    private static function week(Carbon $on, DatePreset $preset): self
    {
        $start = $on->copy()->startOfWeek(Carbon::SATURDAY);

        return new self($start, $start->copy()->addDays(6), $preset);
    }

    private static function fiscalYear(Carbon $on, int $offset, DatePreset $preset): self
    {
        $startMonth = max(1, min(12, (int) Settings::get('fiscal_year_start_month', 1)));

        $start = $on->copy()->startOfMonth()->setMonth($startMonth);

        if ($on->month < $startMonth) {
            $start->subYear();
        }

        $start->addYears($offset);

        return new self($start, $start->copy()->addYear()->subDay(), $preset);
    }

    private static function day(DateTimeInterface|string $value): Carbon
    {
        return Carbon::parse($value)->startOfDay();
    }
}
