<?php

namespace App\Livewire\Limits;

use App\Domain\Expenses\DTOs\CategoryLimitRow;
use App\Domain\Expenses\DTOs\LimitDigest;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The limits page: every category that is over its maximum, close to it,
 * or short of its minimum — with the total overspend at the head of the
 * first list.
 *
 * The long form of what the banners say in a sentence. A banner names
 * three categories and counts the rest; this names all of them, with the
 * figures each one is measured by and the bar that shows the ratio at a
 * glance.
 *
 * Three sections of the same shape, so the difference between them is
 * data rather than three blocks of near-identical markup: which limit a
 * section is measured against, and which figure is the one worth reading
 * first.
 */
class Overview extends Component
{
    #[On('expenses-changed')]
    #[On('categories-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics): View
    {
        $states = $analytics->categories()->limitStates();

        return view('livewire.limits.overview', [
            'sections' => [
                $this->section('exceeded', $states['exceeded'], 'circle-alert', 'max', 'over_amount'),
                $this->section('near_max', $states['near_max'], 'alert-triangle', 'max', 'remaining'),
                $this->section('under_min', $states['under_min'], 'info', 'min', 'shortfall'),
            ],
        ]);
    }

    /**
     * One section of the page.
     *
     * @param  string  $limit  which of the category's two limits this section is about
     * @param  string  $figure  the field whose column heads the section
     * @return array<string, mixed>
     */
    private function section(
        string $key,
        LimitDigest $digest,
        string $icon,
        string $limit,
        string $figure,
    ): array {
        return [
            'key' => $key,
            'icon' => $icon,
            'limit' => $limit,
            'figure' => $figure,
            'summary' => $digest->isEmpty() ? null : trans_choice('limits.banner.'.$key, $digest->count(), [
                'count' => Format::number($digest->count()),
                'total' => money($digest->total),
            ]),
            'rows' => $digest->rows->map(fn (CategoryLimitRow $row) => [
                'id' => $row->categoryId,
                'name' => $row->name,
                'report' => $row->report,
                'limit' => $limit === 'min' ? $row->report->min : $row->report->max,
                'figure' => match ($figure) {
                    'over_amount' => $row->report->overAmount,
                    'remaining' => $row->report->remaining,
                    default => $row->report->shortfall,
                },
            ])->all(),
        ];
    }
}
