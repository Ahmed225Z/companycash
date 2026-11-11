<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\CategoryMovement;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Support\Format;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * What changed: the five categories that rose most against the period
 * before, and the five that fell most.
 *
 * Every other widget on this screen says what the money did; this one says
 * what is different about it. A total that moved five percent is one
 * number — the same five percent split into "advances up thirty, marketing
 * down twenty" is something somebody can act on.
 *
 * The comparison is the period before the chosen one, which on the default
 * period is last month — the specification's "against the previous month"
 * read the way D-039 reads every comparison on this screen: the baseline
 * belongs to the period, so narrowing the filter to a quarter compares it
 * with the quarter before rather than with a month. A period with nothing
 * before it (an open-ended custom range, all time) has no baseline, and
 * the widget says so instead of inventing one.
 *
 * A rise is drawn as bad news and a fall as good, the same way the KPI
 * cards above read their own change: every figure on this screen is money
 * going out.
 */
class Movers extends Component
{
    use ReadsPeriod;

    /**
     * An expense or a category changed under the figures.
     */
    #[On('expenses-changed')]
    #[On('categories-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics): View
    {
        $range = $this->range();
        $previous = $range->previous();
        $digest = $analytics->categories()->movers($range);

        return view('livewire.dashboard.movers', [
            'range' => $range,
            'against' => $previous === null ? null : __('dashboard.range.against', [
                'from' => Format::date($previous->start),
                'to' => Format::date($previous->end),
            ]),
            'up' => $this->rows($digest->up),
            'down' => $this->rows($digest->down),
            'empty' => $digest->isEmpty(),
        ]);
    }

    /**
     * One side of the list, written out.
     *
     * The size of the move is printed without its sign — which way it went
     * is already an arrow and a colour, and a minus beside a red arrow is
     * the same thing said twice.
     *
     * @param  Collection<int, CategoryMovement>  $movements
     * @return list<array{name: string, change: string, percent: ?string, current: string, previous: string, query: array<string, string>}>
     */
    private function rows(Collection $movements): array
    {
        return $movements->map(fn (CategoryMovement $movement) => [
            'name' => $movement->name,
            'change' => Format::money($movement->magnitude()),
            // Nothing was spent here last time, so there is no percentage
            // to write: the category is new to the period, not up by
            // infinity.
            'percent' => $movement->changePercent === null
                ? null
                : Format::percent(abs($movement->changePercent)),
            'current' => Format::money($movement->current),
            'previous' => Format::money($movement->previous),
            'query' => $this->query($movement->categoryId),
        ])->all();
    }

    /**
     * The expenses behind a row: that category, over the period being read.
     *
     * The filter's own keys are passed straight through, so the table
     * opens on the period the dashboard is showing rather than on its own
     * default — and an empty key is left out so the table keeps its
     * default rather than being handed a blank one.
     *
     * @return array<string, string>
     */
    private function query(int $category): array
    {
        return array_filter([
            'category' => (string) $category,
            'period' => $this->preset,
            'from' => $this->from,
            'to' => $this->to,
        ], fn (string $value) => $value !== '');
    }
}
