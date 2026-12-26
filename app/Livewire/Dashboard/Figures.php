<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\BreakdownSlice;
use App\Domain\Expenses\DTOs\CategoryTotal;
use App\Domain\Expenses\DTOs\Metric;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The figures of §8 that are one number each and had no card: the
 * averages, the pace of the month, yesterday and the week — and beside
 * them the two short lists nobody could see, the smallest categories and
 * the split by kind (P11.3).
 *
 * The numbers keep the periods their names give them, as the four cards
 * at the top do (D-039). The two lists have no period of their own, so
 * they follow the filter.
 */
class Figures extends Component
{
    use ReadsPeriod;

    #[On('expenses-changed')]
    #[On('categories-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics): View
    {
        $range = $this->range();
        $pace = $analytics->pace();

        $figures = [
            $this->figure('yesterday', $analytics->yesterday()),
            $this->figure('week', $analytics->thisWeek()),
            $this->figure('all_time', $analytics->allTime()),
            ['key' => 'daily_average', 'value' => Format::money($pace->dailyAverage), 'note' => null],
            ['key' => 'monthly_average', 'value' => Format::money($pace->monthlyAverage), 'note' => null],
            ['key' => 'average_transaction', 'value' => Format::money($pace->averageTransaction), 'note' => null],
            ['key' => 'days_remaining', 'value' => Format::number($pace->daysRemaining), 'note' => null],
        ];

        if ($pace->hasCeiling()) {
            $figures[] = [
                'key' => 'allowance',
                'value' => Format::money($pace->remainingAllowance),
                'note' => $pace->onTrack()
                    ? null
                    : __('dashboard.metrics.overspend', ['amount' => Format::money($pace->projectedOverspend)]),
            ];
        }

        return view('livewire.dashboard.figures', [
            'range' => $range,
            'figures' => $figures,
            'smallest' => $analytics->categories()->bottom($range)
                ->map(fn (CategoryTotal $total) => [
                    'label' => $total->name,
                    'value' => Format::money($total->value),
                    'share' => Format::percent($total->share),
                ])->all(),
            'kinds' => $analytics->patterns()->categoryTypes($range)->slices
                ->map(fn (BreakdownSlice $slice) => [
                    'label' => $slice->label,
                    'value' => Format::money($slice->value),
                    'share' => Format::percent($slice->share),
                ])->all(),
        ]);
    }

    /**
     * @return array{key: string, value: string, note: ?string}
     */
    private function figure(string $key, Metric $metric): array
    {
        return [
            'key' => $key,
            'value' => Format::money($metric->value),
            'note' => $metric->hasComparison()
                ? __('dashboard.metrics.before', ['amount' => Format::money($metric->previous)])
                : null,
        ];
    }
}
