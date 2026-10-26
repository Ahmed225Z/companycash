<?php

namespace App\Livewire\Limits;

use App\Domain\Expenses\Services\AnalyticsService;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The count in the topbar.
 *
 * The same overspend the banners report, carried on every screen rather
 * than only the ones that show a banner: somebody filling in settings
 * should still be able to see that three categories are over their
 * limit. It is a link to the limits page, because a number with no way
 * to the detail behind it is a riddle.
 */
class Bell extends Component
{
    #[On('expenses-changed')]
    #[On('categories-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics): View
    {
        $digest = $analytics->categories()->overLimit();

        return view('livewire.limits.bell', [
            'count' => $digest->count(),
            // Nine or more is "many": a two-digit count in a pill that size
            // is unreadable, and the page behind it has the exact figure.
            'badge' => Format::number(min($digest->count(), 9)),
            'overflow' => $digest->count() > 9,
            'label' => $digest->isEmpty()
                ? __('limits.bell.clear')
                : trans_choice('limits.bell.exceeded', $digest->count(), [
                    'count' => Format::number($digest->count()),
                    'total' => money($digest->total),
                ]),
        ]);
    }
}
