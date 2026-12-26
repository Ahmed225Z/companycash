<?php

namespace App\Livewire\Reporting;

use App\Domain\Access\Enums\Ability;
use App\Domain\Reporting\Services\Indicators as Readings;
use App\Livewire\Concerns\ChoosesMonth;
use App\Support\Format;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * The eight indicators of a month, beside the month before it (§10-أ).
 */
class Indicators extends Component
{
    use ChoosesMonth;

    public function mount(): void
    {
        $this->authorize(Ability::ReadFinancialReports->value);
        $this->settleMonth();
    }

    public function render(Readings $readings): View
    {
        $month = $this->chosenMonth();
        $before = array_column($readings->in($month->copy()->subMonth()), null, 'key');

        $cards = array_map(fn (array $line) => [
            'key' => $line['key'],
            'alert' => $line['alert'],
            'known' => $line['value'] !== null,
            'value' => self::written($line),
            'before' => self::written($before[$line['key']]),
            'limit' => __('indicators.limits.'.$line['key'], ['limit' => (string) $line['limit']]),
        ], $readings->in($month));

        return view('livewire.reporting.indicators', [
            'cards' => $cards,
            'alerts' => count(array_filter($cards, fn (array $card) => $card['alert'])),
            'latest' => today()->format('Y-m'),
        ]);
    }

    /**
     * @param  array{value: string|float|null, money: bool}  $line
     */
    private static function written(array $line): string
    {
        return match (true) {
            $line['value'] === null => __('indicators.no_income'),
            $line['money'] => Format::money($line['value']),
            default => Format::percent($line['value']),
        };
    }
}
