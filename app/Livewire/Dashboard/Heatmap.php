<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\Breakdown;
use App\Domain\Expenses\DTOs\BreakdownSlice;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\HeatmapDay;
use App\Domain\Expenses\DTOs\PeakDay;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Support\Format;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * A year of days as a calendar: a square per day, a column per week, and
 * the colour of a square is how much went out on it.
 *
 * This is the one widget on the dashboard that answers "when", and it
 * answers it twice off the same grid. Read down a column it is the week;
 * read along a row it is the day of the week — so the seven row totals
 * underneath are the weekday distribution the specification asks for
 * rather than a second card drawing the same figures over a period of its
 * own (D-045).
 *
 * Twelve months, anchored on the end of the chosen period, which is the
 * rule every span on this screen follows (D-041). The anchor is never
 * later than today: a calendar whose last fortnight is drawn as quiet days
 * says the money stopped, when all it means is that the days have not
 * happened yet.
 *
 * The grid starts on a Saturday because the week starts on a Saturday
 * here, and it reads from the side the language reads from — the columns
 * are laid out in date order and the direction is the document's, so
 * nothing in here has to know which way that is.
 */
class Heatmap extends Component
{
    use ReadsPeriod;

    /**
     * Colour steps above zero.
     *
     * Four, and the busiest day of the year is the only thing that decides
     * where the others land: the squares carry a share of that day
     * (HeatmapDay::$intensity), so a quiet year is not repainted as a busy
     * one by its own scale.
     */
    private const STEPS = 4;

    /**
     * An expense was saved, moved or deleted somewhere on the page.
     */
    #[On('expenses-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics): View
    {
        $window = $this->window();
        $patterns = $analytics->patterns();

        $squares = $patterns->heatmap($window);
        $weekdays = $patterns->weekdays($window);
        $peak = $patterns->peakDay($window);

        $names = $this->names($weekdays);

        return view('livewire.dashboard.heatmap', [
            'window' => $window,
            'span' => __('dashboard.heatmap.span', ['date' => Format::date($window->end)]),
            'reading' => __('dashboard.heatmap.reading', [
                'from' => Format::date($window->start),
                'to' => Format::date($window->end),
            ]),
            'columns' => $this->columns($squares, $names, $peak),
            'rows' => $this->rows($weekdays),
            'peak' => $peak->exists()
                ? __('dashboard.heatmap.peak', [
                    'date' => Format::date($peak->date),
                    'value' => Format::money($peak->value),
                ])
                : null,
            'total' => Format::money($weekdays->total),
            'empty' => ! Money::isPositive($weekdays->total),
        ]);
    }

    /**
     * The year the grid draws: whole weeks, ending where the period does.
     *
     * The start is pulled back to the Saturday of its week so that every
     * column is a full week and the first square of the first column is
     * the first row — which is what makes "starts on a Saturday" a
     * property of the data rather than of the stylesheet.
     */
    private function window(): DateRange
    {
        $filter = $this->range();
        $today = today();

        $end = $filter->end === null || $filter->end->gt($today) ? $today->copy() : $filter->end->copy();

        return DateRange::custom(
            $end->copy()->subMonthsNoOverflow(11)->startOfMonth()->startOfWeek(Carbon::SATURDAY),
            $end,
        );
    }

    /**
     * The seven weekday names, by the row they sit on.
     *
     * Taken from the weekday totals rather than formatted again here: the
     * row label and the row total are the same row, and one of them being
     * written somewhere else is how they come to disagree.
     *
     * @return array<int, string>
     */
    private function names(Breakdown $weekdays): array
    {
        return $weekdays->slices
            ->mapWithKeys(fn (BreakdownSlice $slice) => [(int) $slice->key => $slice->label])
            ->all();
    }

    /**
     * The grid, a week to a column, oldest first.
     *
     * The squares arrive as one run of consecutive days starting on a
     * Saturday, so chunking them by seven is the calendar: a short last
     * chunk is this week, which has not finished yet.
     *
     * @param  Collection<int, HeatmapDay>  $squares
     * @param  array<int, string>  $names
     * @return list<array{label: string, days: list<array{date: string, level: int, peak: bool, tooltip: string}>}>
     */
    private function columns(Collection $squares, array $names, PeakDay $peak): array
    {
        $columns = [];
        $labelled = [];

        foreach ($squares->chunk(7) as $week) {
            $days = [];
            $label = '';

            foreach ($week as $square) {
                $month = substr($square->date, 0, 7);

                // A month is named on the column it opens in, once — and
                // only if that column holds its first week, so the month
                // the window happens to start halfway through is not
                // labelled over somebody else's column.
                if (! isset($labelled[$month])) {
                    $labelled[$month] = true;

                    if ((int) substr($square->date, 8, 2) <= 7) {
                        $label = Format::monthShort($square->date);
                    }
                }

                $days[] = [
                    'date' => $square->date,
                    'level' => $this->level($square),
                    'peak' => $peak->date === $square->date,
                    'tooltip' => $this->tooltip($square, $names),
                ];
            }

            $columns[] = ['label' => $label, 'days' => $days];
        }

        return $columns;
    }

    /**
     * Which colour step a day lands on.
     *
     * Zero is its own step rather than the bottom of the scale: a day
     * nothing went out on is not a faint version of a day something did.
     */
    private function level(HeatmapDay $square): int
    {
        if ($square->intensity <= 0.0) {
            return 0;
        }

        return max(1, min(self::STEPS, (int) ceil($square->intensity * self::STEPS)));
    }

    /**
     * What hovering a square says: which day it is, and what went out.
     *
     * Written here, on the server, like every other figure a chart prints
     * (D-041): the separators, the numerals and the currency are the
     * system's to decide, not the browser's.
     *
     * @param  array<int, string>  $names
     */
    private function tooltip(HeatmapDay $square, array $names): string
    {
        $parameters = [
            'weekday' => $names[$square->weekday] ?? '',
            'date' => Format::date($square->date),
        ];

        if (! Money::isPositive($square->value)) {
            return __('dashboard.heatmap.quiet', $parameters);
        }

        return __('dashboard.heatmap.day', [
            ...$parameters,
            'value' => Format::money($square->value),
        ]);
    }

    /**
     * The grid read along its rows: a weekday, its total, and its share.
     *
     * In week order rather than biggest first — these are the rows of the
     * calendar above, and reordering them would detach the label from the
     * row it names. The bar is read against the heaviest weekday, the same
     * way the ranking reads its bars against the biggest category: seven
     * bars at a seventh each would say nothing about the difference
     * between them.
     *
     * @return list<array{label: string, value: string, compact: string, share: string, width: float}>
     */
    private function rows(Breakdown $weekdays): array
    {
        // The slices arrive biggest first, so the first one is the day the
        // money tends to go out on.
        $heaviest = $weekdays->slices->first()?->value ?? Money::ZERO;

        return $weekdays->slices
            ->sortBy(fn (BreakdownSlice $slice) => (int) $slice->key)
            ->map(fn (BreakdownSlice $slice) => [
                'label' => $slice->label,
                'value' => Format::money($slice->value),
                'compact' => Format::moneyCompact($slice->value),
                'share' => Format::percent($slice->share),
                'width' => Money::isZero($heaviest)
                    ? 0.0
                    : min(100.0, Money::percentOf($slice->value, $heaviest)),
            ])
            ->values()
            ->all();
    }
}
