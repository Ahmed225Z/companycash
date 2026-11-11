<?php

namespace App\Domain\Expenses\Enums;

use App\Domain\Expenses\DTOs\DateRange;
use Illuminate\Support\Carbon;

/**
 * How far back the trend chart runs, and at what resolution.
 *
 * This is not a second period filter. The dashboard's filter decides
 * *when* the screen is being read — the trend's span decides *how much
 * history* is drawn behind that moment, which is a different question and
 * has a different answer per chart (D-041). So a span is always anchored
 * on the end of the chosen period: narrow the dashboard to last month and
 * the six-month trend becomes the six months ending there.
 *
 * Thirty days are read a day at a time; half a year and a year are read a
 * month at a time. A year of daily points is a smear, and six monthly
 * points are a shape.
 */
enum TrendSpan: string
{
    case Days30 = 'last_30_days';
    case Months6 = 'last_6_months';
    case Months12 = 'last_12_months';

    /**
     * The span a request is asking for, falling back to the default the
     * specification names — six months.
     */
    public static function fromQuery(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Months6;
    }

    /**
     * The spans on offer, in order.
     *
     * @return list<self>
     */
    public static function all(): array
    {
        return [self::Days30, self::Months6, self::Months12];
    }

    /**
     * Each span is one of the periods the system already names, so the
     * chips read in the same words as the filter above them.
     */
    public function preset(): DatePreset
    {
        return match ($this) {
            self::Days30 => DatePreset::Last30Days,
            self::Months6 => DatePreset::Last6Months,
            self::Months12 => DatePreset::Last12Months,
        };
    }

    public function label(): string
    {
        return $this->preset()->label();
    }

    /**
     * A point per day, or a point per month.
     */
    public function daily(): bool
    {
        return $this === self::Days30;
    }

    /**
     * The window to draw, ending where the chosen period ends.
     *
     * A period still running — or one that has not happened yet — ends
     * today as far as a trend is concerned: drawing the rest of this month
     * as a flat line at zero would be a forecast nobody made.
     */
    public function window(DateRange $filter): DateRange
    {
        $anchor = $this->anchor($filter);

        return match ($this) {
            self::Days30 => DateRange::custom($anchor->copy()->subDays(29), $anchor),
            self::Months6 => DateRange::custom(
                $anchor->copy()->subMonthsNoOverflow(5)->startOfMonth(),
                $anchor->copy()->endOfMonth(),
            ),
            self::Months12 => DateRange::custom(
                $anchor->copy()->subMonthsNoOverflow(11)->startOfMonth(),
                $anchor->copy()->endOfMonth(),
            ),
        };
    }

    /**
     * The same span again, immediately before the window — the faint line.
     *
     * Months are stepped back by months rather than by days, so six months
     * are compared with six months and not with the hundred and eighty-odd
     * days that happen to sit behind them.
     */
    public function previous(DateRange $window): DateRange
    {
        $start = $window->start;

        return match ($this) {
            self::Days30 => DateRange::custom($start->copy()->subDays(30), $start->copy()->subDay()),
            self::Months6 => DateRange::custom($start->copy()->subMonthsNoOverflow(6), $start->copy()->subDay()),
            self::Months12 => DateRange::custom($start->copy()->subMonthsNoOverflow(12), $start->copy()->subDay()),
        };
    }

    /**
     * The day the window ends on.
     */
    private function anchor(DateRange $filter): Carbon
    {
        $today = today();
        $end = $filter->end;

        return $end === null || $end->gt($today) ? $today->copy() : $end->copy();
    }
}
