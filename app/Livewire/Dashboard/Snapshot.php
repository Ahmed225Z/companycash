<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * What the chosen period comes to: the total, how many expenses made it,
 * and how that compares with the period before.
 *
 * It is the first thing on the dashboard to read the global filter, and
 * for now it is the only one — the KPI cards, the charts and the lists
 * arrive in P7.2 onwards and will follow the same filter through the same
 * trait. Being first, it is also what proves the wiring: the figures here
 * move when a chip is pressed, and they are already right when a
 * ?period=… link is opened cold.
 *
 * Every figure comes from AnalyticsService. Nothing on this screen is
 * allowed to add anything up for itself.
 */
class Snapshot extends Component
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
        $metric = $analytics->spending($range);

        return view('livewire.dashboard.snapshot', [
            'range' => $range,
            'metric' => $metric,
            'period' => $this->describe($range),
            'comparison' => $this->comparison($range),
            'count' => Format::number($metric->count ?? 0),
        ]);
    }

    /**
     * The period in words: the preset's own name, or the two dates.
     */
    private function describe(DateRange $range): string
    {
        if ($range->preset !== DatePreset::Custom) {
            return $range->preset->label();
        }

        return __('dashboard.range.applied', [
            'from' => $range->start === null ? __('dashboard.range.open') : Format::date($range->start),
            'to' => $range->end === null ? __('dashboard.range.open') : Format::date($range->end),
        ]);
    }

    /**
     * What the change is being measured against, or nothing when there is
     * no earlier period to measure against — an open-ended custom range
     * has nothing before it.
     */
    private function comparison(DateRange $range): ?string
    {
        $previous = $range->previous();

        if ($previous === null) {
            return null;
        }

        return __('dashboard.range.against', [
            'from' => Format::date($previous->start),
            'to' => Format::date($previous->end),
        ]);
    }
}
