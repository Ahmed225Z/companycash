<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\CategoryBand;
use App\Domain\Expenses\DTOs\CategoryStack;
use App\Domain\Expenses\Enums\TrendSpan;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The top categories against each other, month by month, stacked.
 *
 * Where the trend says how much was spent and the ring says on what, this
 * says both at once: six columns, a band per category, and the whole
 * column is the month. It is the chart that answers "which category is
 * growing", which neither of the other two can.
 *
 * Six months, anchored on the end of the chosen period — the same rule the
 * trend's spans follow (D-041). There are no chips here because the
 * specification names one span for this chart, so the only thing it
 * follows is the filter.
 *
 * And it follows the ranking beside it. Drilling into Advances over there
 * turns this into Advances split by person over the same six months: the
 * ranking owns that state and announces it (D-043), this listens, so there
 * is one drill-down on the screen rather than two that can disagree.
 */
class Stack extends Component
{
    use ReadsPeriod;

    /**
     * The category the ranking is drilled into, read from the address bar
     * on the first paint and from the announcement after it — the same two
     * ways ReadsPeriod follows the period. The key belongs to the ranking,
     * so there is no `#[Url]` on it here.
     */
    public string $focus = '';

    public function mount(): void
    {
        $this->focus = (string) request()->query('focus', '');
    }

    #[On(Ranking::EVENT)]
    public function focused(string $category = ''): void
    {
        $this->focus = $category;
    }

    #[On('expenses-changed')]
    #[On('categories-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics): View
    {
        $window = TrendSpan::Months6->window($this->range());
        $parent = $this->parent();

        $stack = $analytics->categories()->stack($window, $parent);

        return view('livewire.dashboard.stack', [
            'window' => $window,
            'parent' => $parent,
            'stack' => $stack,
            'categories' => $stack->labels,
            'series' => array_map(fn (CategoryBand $band) => [
                'name' => $band->name,
                'data' => array_map(fn (string $value) => (float) $value, $band->series->values()),
            ], $stack->bands),
            // What the tooltips print, written here rather than in the
            // browser: one string per column per band (D-041).
            'formatted' => array_map(
                fn (CategoryBand $band) => array_map(
                    fn (string $value) => Format::money($value),
                    $band->series->values(),
                ),
                $stack->bands,
            ),
            'rows' => $this->rows($stack),
            'total' => Format::money($stack->total),
        ]);
    }

    /**
     * The category to split, if the ranking is drilled into one.
     *
     * The id arrives from the query string or from another component, so
     * it is resolved rather than trusted: a category that is not there
     * leaves this chart on the top level (D-021), which is also what the
     * ranking falls back to.
     */
    private function parent(): ?ExpenseCategory
    {
        if ($this->focus === '' || ! ctype_digit($this->focus)) {
            return null;
        }

        return ExpenseCategory::query()->find((int) $this->focus);
    }

    /**
     * The same figures as text: a row per band, a column per month.
     *
     * A canvas says nothing to a screen reader, and these are the figures
     * the widget exists for — so they are in the markup too, which is also
     * what lets a test read what the chart draws.
     *
     * @return list<array{name: string, values: list<string>, total: string}>
     */
    private function rows(CategoryStack $stack): array
    {
        return array_map(fn (CategoryBand $band) => [
            'name' => $band->name,
            'values' => array_map(
                fn (string $value) => Format::money($value),
                $band->series->values(),
            ),
            'total' => Format::money($band->series->total),
        ], $stack->bands);
    }
}
