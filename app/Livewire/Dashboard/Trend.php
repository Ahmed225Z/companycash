<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\Series;
use App\Domain\Expenses\Enums\TrendSpan;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Support\Format;
use App\Support\Money;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The shape of the spending over time: an area with the span before it
 * drawn faintly behind.
 *
 * Two controls end up on this chart and they are not the same control.
 * The dashboard's filter says which moment the screen is being read at,
 * and the chart follows it — narrow the dashboard to last month and this
 * is the history ending there. The chips on the card say how much history
 * that is: thirty days, six months, a year (D-041).
 *
 * Every figure comes from AnalyticsService, which groups and sums in the
 * database, so a span of twelve months costs the same as one of thirty
 * days. The amounts are also formatted here rather than in JavaScript: a
 * tooltip is the chart's version of the figure on a card, and the two have
 * to be written the same way — same separators, same numerals, same
 * currency — which only the server knows.
 */
class Trend extends Component
{
    use ReadsPeriod;

    /**
     * The chart's own key in the address bar.
     *
     * The period keys belong to the filter alone (D-036); this one is
     * nobody else's, and it is here for the same reason the period is: a
     * dashboard somebody sends should open on the view they were looking
     * at, the chart's span included.
     */
    #[Url(as: 'trend', except: 'last_6_months')]
    public string $span = 'last_6_months';

    public function mount(): void
    {
        // A span nobody offers is not a span. Settling it here keeps the
        // lit chip and the drawn window from disagreeing (as in Period).
        $this->span = TrendSpan::fromQuery($this->span)->value;
    }

    public function choose(string $span): void
    {
        $this->span = TrendSpan::fromQuery($span)->value;
    }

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
        $span = TrendSpan::fromQuery($this->span);

        $window = $span->window($this->range());
        $before = $span->previous($window);

        $current = $this->series($analytics, $span, $window);
        $previous = $this->series($analytics, $span, $before);

        return view('livewire.dashboard.trend', [
            'spans' => TrendSpan::all(),
            // Not `span`: Livewire hands the view its public properties
            // too, and the property is the string behind this enum.
            'current' => $span,
            'window' => $window,
            'before' => $before,
            'categories' => $current->labels(),
            'series' => [
                [
                    'name' => __('dashboard.charts.series_current'),
                    'data' => $this->amounts($current),
                ],
                [
                    'name' => __('dashboard.charts.series_previous'),
                    'data' => $this->amounts($previous),
                ],
            ],
            // What the tooltips print, point by point, already written the
            // way the rest of the screen writes money.
            'formatted' => [
                $this->written($current),
                $this->written($previous),
            ],
            'rows' => $this->rows($current, $previous),
            'total' => Format::money($current->total),
            // Nothing spent in either span is an empty chart, not a flat
            // line at zero pretending to be a reading.
            'empty' => Money::isZero($current->total) && Money::isZero($previous->total),
        ]);
    }

    /**
     * A point per day or a point per month, as the span says.
     */
    private function series(AnalyticsService $analytics, TrendSpan $span, DateRange $range): Series
    {
        return $span->daily()
            ? $analytics->dailySeries($range)
            : $analytics->monthlySeries($range);
    }

    /**
     * The figures a chart can draw: numbers, not decimal strings.
     *
     * @return list<float>
     */
    private function amounts(Series $series): array
    {
        return array_map(fn (string $value) => (float) $value, $series->values());
    }

    /**
     * @return list<string>
     */
    private function written(Series $series): array
    {
        return array_map(fn (string $value) => Format::money($value), $series->values());
    }

    /**
     * The same figures as text, for the table behind the picture.
     *
     * A canvas says nothing to a screen reader, and these amounts are the
     * point of the widget — so they exist in the markup too, which is also
     * what lets a test read what the chart is drawing.
     *
     * @return list<array{label: string, value: string, previous: string}>
     */
    private function rows(Series $current, Series $previous): array
    {
        $before = $previous->points;

        return array_map(
            fn ($point, int $index) => [
                'label' => $point->label,
                'value' => Format::money($point->value),
                'previous' => Format::money($before[$index]->value ?? Money::ZERO),
            ],
            $current->points,
            array_keys($current->points),
        );
    }
}
