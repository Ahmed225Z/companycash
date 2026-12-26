<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\CategoryTotal;
use App\Domain\Expenses\DTOs\LimitReport;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Domain\Expenses\Services\LimitChecker;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Support\Format;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The categories ranked by what they spent, with a bar each, and beside
 * every bar how much of its limit that spending has used.
 *
 * Two bars per row, and they measure different things on purpose. The
 * first is the ranking itself — a share of the biggest category at this
 * level, which is what makes the list readable as a chart rather than as a
 * column of numbers. The second is the limit: its length is the share of a
 * ceiling and its colour is a LimitStatus the domain decided (D-027), so a
 * category can be third in the ranking and still be the only red row on
 * the screen.
 *
 * Clicking a category drills into it. The level below replaces the list,
 * the trail above says where you are, and the stacked chart beside it
 * follows — which is the whole point of Advances being one row here and
 * four people one click in. The drill-down is this component's to own
 * (D-043): it writes `focus` into the query string, announces it, and the
 * chart listens, exactly as the period filter and its widgets do.
 */
class Ranking extends Component
{
    use ReadsPeriod;

    /** What the stacked chart beside this list listens for. */
    public const EVENT = 'category-focused';

    /**
     * The category the list is drilled into, as it came from the address
     * bar — a string, like the period's own keys, so that ?focus=nonsense
     * is a value this component can settle rather than a type error.
     *
     * It is never trusted: a focus that is not a category, or is one with
     * nothing underneath it, falls back to the top level where it is read
     * (D-021).
     */
    #[Url(as: 'focus', except: '')]
    public string $focus = '';

    /**
     * Drill into a category, or back out to a level above it.
     *
     * Both directions are the same move: the trail hands over the id it
     * leads to, and an empty one is the top level. Nothing is validated
     * here, because the list itself is where a focus has to make sense —
     * and that is settled against the categories the period actually has.
     */
    public function drill(string $category = ''): void
    {
        $this->focus = $category;

        $this->dispatch(self::EVENT, category: $this->focus);
    }

    #[On('expenses-changed')]
    #[On('categories-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics, LimitChecker $limits): View
    {
        $range = $this->range();

        /** @var Collection<int, CategoryTotal> $totals */
        $totals = $analytics->categories()
            ->totals($range)
            ->keyBy(fn (CategoryTotal $total) => $total->categoryId);

        /** @var Collection<int, LimitReport> $reports */
        $reports = $limits->checkAll();

        $focused = $this->focused($totals);

        $rows = $totals
            ->filter(fn (CategoryTotal $total) => $focused === null
                ? $total->depth === 0
                : $total->parentId === $focused->categoryId)
            ->filter(fn (CategoryTotal $total) => Money::isPositive($total->value))
            ->values();

        // The bars are read against the biggest category at this level,
        // not against the company's total: a level whose rows are all
        // small is still a ranking, and five bars at two percent each
        // would say nothing about the order between them.
        $largest = $rows->first()?->value ?? Money::ZERO;

        // Six months of each, whatever the period: a line needs a run.
        $trends = $analytics->patterns()->trends();

        $branches = $totals
            ->pluck('parentId')
            ->filter()
            ->unique()
            ->all();

        return view('livewire.dashboard.ranking', [
            'range' => $range,
            'focused' => $focused,
            'trail' => $this->trail($totals, $focused),
            'rows' => $rows->map(fn (CategoryTotal $total) => [
                'id' => $total->categoryId,
                'name' => $total->name,
                'value' => Format::money($total->value),
                'share' => Format::percent($total->share),
                'payments' => trans_choice('dashboard.charts.payments', $total->count, [
                    'count' => Format::number($total->count),
                ]),
                // A bar is a picture, so a float is what it needs; every
                // figure printed beside it came from Format.
                'width' => Money::isZero($largest)
                    ? 0.0
                    : min(100.0, Money::percentOf($total->value, $largest)),
                'trend' => array_map('floatval', $trends->get($total->categoryId)?->values() ?? []),
                'report' => $reports->get($total->categoryId),
                'drillable' => in_array($total->categoryId, $branches, true),
            ])->all(),
            'total' => Format::money(Money::sum($rows->map(fn (CategoryTotal $total) => $total->value))),
        ]);
    }

    /**
     * The category the list is drilled into, if the one asked for is a
     * category with a level underneath it.
     *
     * @param  Collection<int, CategoryTotal>  $totals
     */
    private function focused(Collection $totals): ?CategoryTotal
    {
        if ($this->focus === '' || ! ctype_digit($this->focus)) {
            return null;
        }

        $focused = $totals->get((int) $this->focus);

        if ($focused === null) {
            return null;
        }

        // A leaf is not a level. Drilling into one would answer the click
        // with an empty list, so the list stays where it was.
        $hasChildren = $totals->contains(
            fn (CategoryTotal $total) => $total->parentId === $focused->categoryId
        );

        return $hasChildren ? $focused : null;
    }

    /**
     * The way back, nearest root first, ending at where the list is now.
     *
     * Built from the totals already in hand rather than from a walk up the
     * tree, so the trail costs nothing: every category of the period is in
     * that collection, with its parent beside it.
     *
     * @param  Collection<int, CategoryTotal>  $totals
     * @return list<array{id: string, label: string}>
     */
    private function trail(Collection $totals, ?CategoryTotal $focused): array
    {
        $trail = [];

        for ($step = $focused; $step !== null; $step = $totals->get($step->parentId)) {
            $trail[] = ['id' => (string) $step->categoryId, 'label' => $step->name];
        }

        return [
            ['id' => '', 'label' => __('common.categories')],
            ...array_reverse($trail),
        ];
    }
}
