<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\SubscriptionRow;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * What the company pays for every month, and the yearly bill that
 * implies.
 *
 * The figure this card exists for is the one at the bottom of it. A
 * subscription is small by design — nobody queries four hundred a month —
 * and the sum of a dozen of them over a year is the number that nobody
 * adds up until somebody asks for it. So the rows are the monthly rate and
 * the footer is the year.
 *
 * It does not read the period filter, and it is not an exception to
 * D-039 so much as a case of it: the rate is an average over the last six
 * months, the window belongs to the reading, and the domain owns it —
 * `patterns()->subscriptions()` builds its own range. Narrowing the screen
 * to a week would not give a weekly subscription bill, it would give a
 * sixth of a month of noise.
 *
 * A subscription here means a category typed as one, with the payments on
 * it. Only leaves count: a parent would report what its children already
 * did (PatternAnalytics decides that, not this screen).
 */
class Subscriptions extends Component
{
    /** How many months the monthly rate is averaged over. */
    public const MONTHS = 6;

    /**
     * A payment or a category type changed under the rate.
     */
    #[On('expenses-changed')]
    #[On('categories-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics): View
    {
        $digest = $analytics->patterns()->subscriptions(self::MONTHS);

        return view('livewire.dashboard.subscriptions', [
            'months' => self::MONTHS,
            'rows' => $digest->rows->map(fn (SubscriptionRow $row) => [
                'id' => $row->categoryId,
                'name' => $row->name,
                'monthly' => Format::money($row->monthlyAverage),
                'annual' => Format::money($row->projectedAnnual),
                'payments' => trans_choice('dashboard.charts.payments', $row->payments, [
                    'count' => Format::number($row->payments),
                ]),
                'last' => $row->lastPaidAt === null
                    ? __('dashboard.beneficiaries.never')
                    : __('dashboard.beneficiaries.last', [
                        'date' => Format::date($row->lastPaidAt, 'short'),
                    ]),
            ])->all(),
            'monthlyTotal' => Format::money($digest->monthlyTotal),
            'projectedAnnual' => Format::money($digest->projectedAnnual),
            'empty' => $digest->isEmpty(),
        ]);
    }
}
