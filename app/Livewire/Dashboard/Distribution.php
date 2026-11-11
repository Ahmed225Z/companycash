<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\CategoryTotal;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Support\Format;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Where the money went: the top-level categories, each as a share of the
 * whole, with the total in the middle of the ring.
 *
 * Top level only, and rolled up — "السلف" is one slice carrying everything
 * underneath it. A donut with forty slices in it answers nothing, and the
 * sub-categories have their own screens (P6) and their own charts (P7.5).
 *
 * Unlike the four cards above it, this reads the dashboard's filter: a
 * split has no period of its own, so the chosen one is the only one it
 * could mean (D-039).
 */
class Distribution extends Component
{
    use ReadsPeriod;

    /**
     * Arcs on the ring, the gathered one included.
     *
     * A company with twenty root categories would otherwise get twenty
     * slivers in five repeating colours, which is a picture of nothing.
     * The tail is gathered into one arc so the ring still adds up to the
     * figure in its middle, and the categories themselves are ranked in
     * full on their own screen.
     */
    private const ARCS = 8;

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
        $range = $this->range();
        $slices = $analytics->categories()->distribution($range);

        // The ring's own total rather than the period's: a slice that is
        // not drawn cannot be counted in the figure at the centre.
        $total = Money::sum($slices->map(fn (CategoryTotal $slice) => $slice->value));

        $arcs = $this->arcs($slices);

        return view('livewire.dashboard.distribution', [
            'range' => $range,
            'slices' => $slices,
            'labels' => array_column($arcs, 'label'),
            'series' => array_map(fn (array $arc) => (float) $arc['value'], $arcs),
            'formatted' => array_map(fn (array $arc) => Format::money($arc['value']), $arcs),
            'rows' => array_map(fn (array $arc) => [
                'label' => $arc['label'],
                'value' => Format::money($arc['value']),
                'share' => Format::percent($arc['share']),
            ], $arcs),
            'total' => Format::money($total),
            'empty' => $slices->isEmpty(),
        ]);
    }

    /**
     * The arcs to draw: the biggest categories, and the rest together.
     *
     * @param  Collection<int, CategoryTotal>  $slices
     * @return list<array{label: string, value: string, share: float}>
     */
    private function arcs(Collection $slices): array
    {
        $arc = fn (CategoryTotal $slice) => [
            'label' => $slice->name,
            'value' => $slice->value,
            'share' => $slice->share,
        ];

        if ($slices->count() <= self::ARCS) {
            return $slices->map($arc)->all();
        }

        $shown = $slices->take(self::ARCS - 1);
        $rest = $slices->slice(self::ARCS - 1);

        return [
            ...$shown->map($arc)->all(),
            [
                'label' => __('dashboard.charts.other'),
                'value' => Money::sum($rest->map(fn (CategoryTotal $slice) => $slice->value)),
                'share' => (float) $rest->sum(fn (CategoryTotal $slice) => $slice->share),
            ],
        ];
    }
}
