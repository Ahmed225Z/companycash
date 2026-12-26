<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/**
 * A screen that reads one month, named in its address.
 *
 * What reaches it from a link is read rather than trusted, and a month
 * that has not come yet is this one: there is nothing in it to read.
 */
trait ChoosesMonth
{
    #[Url(except: '')]
    public string $month = '';

    public function updatedMonth(): void
    {
        $this->settleMonth();
    }

    protected function settleMonth(): void
    {
        $now = today()->format('Y-m');

        if (preg_match('/^(19|20)\d\d-(0[1-9]|1[0-2])$/', $this->month) !== 1 || $this->month > $now) {
            $this->month = $now;
        }
    }

    protected function chosenMonth(): Carbon
    {
        return Carbon::parse($this->month.'-01');
    }
}
