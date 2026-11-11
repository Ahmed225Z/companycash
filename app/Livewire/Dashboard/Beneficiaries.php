<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\BeneficiaryTotal;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Who the money went to: the name, what they took, over how many
 * payments, and when the last one was.
 *
 * Advances are the reason this widget is on the screen at all. Every other
 * card here reads the money by category, and "Advances: 42,000" is a
 * figure nobody can act on — the same figure split by person is a list of
 * who owes what, which is the question that actually gets asked at the end
 * of a month.
 *
 * It reads the dashboard's filter as it is: who took money is a question
 * about a period and nothing else, which is the case the filter was built
 * for (D-039). The bar beside each name is their share of what this list
 * accounts for, so the rows read as a chart rather than as five amounts.
 */
class Beneficiaries extends Component
{
    use ReadsPeriod;

    /** How many names the list carries. */
    public const SIZE = 8;

    /**
     * An expense was saved, moved or deleted somewhere on the page — a
     * quick entry with a beneficiary on it lands here.
     */
    #[On('expenses-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics): View
    {
        $range = $this->range();
        $rows = $analytics->categories()->beneficiaries($range, self::SIZE);

        // The share is read against the top row rather than against the
        // whole, so the longest bar is always full: this is a ranking of
        // eight names, not a split of everything that was spent, and most
        // of the period's money went to categories nobody is named on.
        $top = $rows->isEmpty() ? '0' : $rows->first()->value;

        return view('livewire.dashboard.beneficiaries', [
            'range' => $range,
            'rows' => $rows->map(fn (BeneficiaryTotal $row) => [
                'name' => $row->name,
                'value' => Format::money($row->value),
                'share' => Format::percent($row->share),
                'width' => (float) $top > 0
                    ? round(((float) $row->value / (float) $top) * 100, 2)
                    : 0,
                'payments' => trans_choice('dashboard.charts.payments', $row->count, [
                    'count' => Format::number($row->count),
                ]),
                'last' => $row->lastSpentAt === null
                    ? __('dashboard.beneficiaries.never')
                    : __('dashboard.beneficiaries.last', [
                        'date' => Format::date($row->lastSpentAt, 'short'),
                    ]),
                'query' => $this->query($row->name),
            ])->all(),
            'empty' => $rows->isEmpty(),
        ]);
    }

    /**
     * The expenses behind a name: that beneficiary, over the period being
     * read. The filter's own keys go straight through, and an empty one is
     * left out so the table keeps its default — the same way the movers
     * hand their rows over.
     *
     * @return array<string, string>
     */
    private function query(string $name): array
    {
        return array_filter([
            'beneficiary' => $name,
            'period' => $this->preset,
            'from' => $this->from,
            'to' => $this->to,
        ], fn (string $value) => $value !== '');
    }
}
