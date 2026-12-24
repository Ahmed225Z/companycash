<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\BreakdownSlice;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * How the money left the company: cash, bank, card, wallet, or filed
 * without a method — each as a ring, longest first.
 *
 * Radial bars rather than a second donut on purpose. The ring above this
 * one is a share of a whole and has to add up to the figure in its middle;
 * this is five independent shares read against each other, and five arcs
 * of different lengths are easier to compare than five slices of one
 * circle when four of them are small.
 *
 * It reads the dashboard's filter as it is. A split has no period of its
 * own, which is exactly the case D-039 draws the line around: the chosen
 * period is the only thing it could mean.
 */
class Methods extends Component
{
    use ReadsPeriod;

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
        $breakdown = $analytics->patterns()->paymentMethods($range);

        return view('livewire.dashboard.methods', [
            'range' => $range,
            'labels' => $breakdown->slices->map(fn (BreakdownSlice $slice) => $slice->label)->all(),
            // A radial bar is drawn as a percentage of its ring, so the
            // share is the series; the amount behind it is handed over
            // written, for the figure in the middle (D-041).
            'series' => $breakdown->slices
                ->map(fn (BreakdownSlice $slice) => round($slice->share, 1))
                ->all(),
            'formatted' => $breakdown->slices
                ->map(fn (BreakdownSlice $slice) => Format::money($slice->value))
                ->all(),
            'rows' => $breakdown->slices->map(fn (BreakdownSlice $slice) => [
                'key' => $slice->key,
                'label' => $slice->label,
                'value' => Format::money($slice->value),
                'share' => Format::percent($slice->share),
                'payments' => trans_choice('dashboard.charts.payments', $slice->count, [
                    'count' => Format::number($slice->count),
                ]),
            ])->all(),
            'total' => Format::money($breakdown->total),
            'empty' => $breakdown->isEmpty(),
        ]);
    }
}
