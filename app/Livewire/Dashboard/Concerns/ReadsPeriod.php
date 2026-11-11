<?php

namespace App\Livewire\Dashboard\Concerns;

use App\Domain\Expenses\DTOs\DateRange;
use App\Livewire\Dashboard\Period;
use Livewire\Attributes\On;

/**
 * What every dashboard widget needs: the period, and nothing else.
 *
 * A widget using this follows the filter in both directions. On the first
 * paint it reads the query string itself, so a link that was sent with
 * ?period=last_month opens with every widget already on last month rather
 * than on the default for a frame. Afterwards it listens for the filter's
 * announcement, so changing the period re-renders the widgets without the
 * page navigating.
 *
 * It deliberately does not carry `#[Url]`: the filter owns the address
 * bar, and ten widgets writing the same key would be ten components
 * pushing history entries over each other.
 */
trait ReadsPeriod
{
    public string $preset = '';

    public string $from = '';

    public string $to = '';

    /**
     * Livewire calls this beside the component's own mount().
     */
    public function mountReadsPeriod(): void
    {
        $query = request()->query();

        $this->preset = (string) ($query['period'] ?? '');
        $this->from = (string) ($query['from'] ?? '');
        $this->to = (string) ($query['to'] ?? '');
    }

    #[On(Period::EVENT)]
    public function periodChanged(string $preset, string $start = '', string $end = ''): void
    {
        $this->preset = $preset;
        $this->from = $start;
        $this->to = $end;
    }

    /**
     * The period to read this widget's figures over.
     */
    protected function range(): DateRange
    {
        return DateRange::fromQuery($this->preset, $this->from, $this->to);
    }
}
