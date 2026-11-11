<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\Metric;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Services\AnalyticsService;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The four figures the dashboard opens with.
 *
 * Spending today, this month against last month, this year against last
 * year, and where this month lands if it carries on at the rate it has
 * been going. Every one of them is read from AnalyticsService: there is no
 * arithmetic on this screen. The one figure that is composed rather than
 * read — the projection measured against last month's actual total — is
 * composed by the domain's own Metric, so its percentage and its direction
 * are worked out exactly the way the other three cards' are.
 *
 * These four do not follow the period filter, and that is deliberate: a
 * card that says "spent today" read over last month is not that card any
 * more. Their periods are their identity (D-039), and the figure that does
 * follow the filter is the snapshot beside them.
 *
 * Each card is a link into the expenses table with its own period already
 * applied, so the number is also the way to the rows behind it.
 */
class Kpis extends Component
{
    /**
     * An expense was saved, moved or deleted somewhere on the page.
     *
     * Nothing to do but render again: the figures are read from the state
     * of the data, never patched from what a save happened to return
     * (D-027), so a re-read is the whole of the update.
     */
    #[On('expenses-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics): View
    {
        // Asked for once and used twice: the month's own card, and the
        // baseline the projection is measured against.
        $month = $analytics->thisMonth();
        $pace = $analytics->pace();
        $sixMonths = $analytics->lastSixMonths()->values();

        return view('livewire.dashboard.kpis', [
            'cards' => [
                [
                    'label' => __('dashboard.kpi.today'),
                    'metric' => $analytics->today(),
                    'against' => __('dashboard.kpi.vs_yesterday'),
                    'icon' => 'calendar',
                    'series' => $analytics->lastThirtyDays()->values(),
                    'period' => DatePreset::Today,
                ],
                [
                    'label' => __('dashboard.kpi.month'),
                    'metric' => $month,
                    'against' => __('dashboard.kpi.vs_last_month'),
                    'icon' => 'calendar-range',
                    'series' => $sixMonths,
                    'period' => DatePreset::ThisMonth,
                ],
                [
                    'label' => __('dashboard.kpi.year'),
                    'metric' => $analytics->thisYear(),
                    'against' => __('dashboard.kpi.vs_last_year'),
                    'icon' => 'chart-column',
                    'series' => $analytics->lastTwelveMonths()->values(),
                    'period' => DatePreset::ThisYear,
                ],
                [
                    'label' => __('dashboard.kpi.projection'),
                    'metric' => Metric::of($pace->projectedMonthTotal, $month->previous),
                    'against' => __('dashboard.kpi.vs_last_month'),
                    'icon' => 'trending-up',
                    'series' => $this->landing($sixMonths, $pace->projectedMonthTotal),
                    // The projection is about this month, so the rows
                    // behind it are this month's rows.
                    'period' => DatePreset::ThisMonth,
                ],
            ],
        ]);
    }

    /**
     * The months behind, and where this one is heading.
     *
     * The six-month series ends on the month in progress, which on the
     * third of the month is a figure still on its way up rather than one
     * that can be put beside the five finished months before it. Swapping
     * that last point for the projection is what makes the shape readable:
     * five months that happened, and the one being forecast.
     *
     * @param  list<string>  $months
     * @return list<string>
     */
    private function landing(array $months, string $projection): array
    {
        if ($months === []) {
            return [];
        }

        $months[count($months) - 1] = $projection;

        return $months;
    }
}
