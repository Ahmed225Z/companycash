<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\Series;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The month building up day by day, over the month before it (§8, 30):
 * are we ahead of last month or behind it, on the same day.
 *
 * The month is the one the chosen period ends in, and a month still
 * running stops today: a flat line to the thirty-first would be a
 * forecast nobody made.
 */
class Cumulative extends Component
{
    use ReadsPeriod;

    #[On('expenses-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics): View
    {
        $end = $this->range()->end;
        $anchor = $end === null || $end->gt(today()) ? today() : $end->copy();
        $before = $anchor->copy()->subMonthNoOverflow();

        $closes = $anchor->isSameMonth(today()) ? today() : $anchor->copy()->endOfMonth();
        $patterns = $analytics->patterns();

        $current = $patterns->cumulative(DateRange::custom($anchor->copy()->startOfMonth(), $closes));
        $previous = $patterns->cumulative(DateRange::custom($before->copy()->startOfMonth(), $before->copy()->endOfMonth()));

        // The days of the longer of the two, so neither line is cut.
        $days = max(count($current->points), count($previous->points));

        // The same day of the month before, for the sentence under it.
        $sameDay = min(count($current->points), count($previous->points)) - 1;

        return view('livewire.dashboard.cumulative', [
            'months' => [$anchor->translatedFormat('F Y'), $before->translatedFormat('F Y')],
            'categories' => array_map(fn (int $day) => Format::number($day), range(1, $days)),
            'series' => [
                ['name' => $anchor->translatedFormat('F Y'), 'data' => $this->amounts($current, $days)],
                ['name' => $before->translatedFormat('F Y'), 'data' => $this->amounts($previous, $days)],
            ],
            'formatted' => [$this->written($current, $days), $this->written($previous, $days)],
            'reached' => Format::money($current->lastPoint()?->value),
            'against' => Format::money($previous->points[$sameDay]->value),
        ]);
    }

    /**
     * @return list<float|null>
     */
    private function amounts(Series $series, int $days): array
    {
        return array_pad(array_map(fn (string $value) => (float) $value, $series->values()), $days, null);
    }

    /**
     * @return list<string>
     */
    private function written(Series $series, int $days): array
    {
        return array_pad(array_map(fn (string $value) => Format::money($value), $series->values()), $days, '');
    }
}
