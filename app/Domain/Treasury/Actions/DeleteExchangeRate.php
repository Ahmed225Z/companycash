<?php

namespace App\Domain\Treasury\Actions;

use App\Domain\Treasury\Models\ExchangeRate;
use App\Support\ActivityLogger;

/**
 * Removes a recorded rate.
 *
 * Safe to remove at any time, and that is the whole point of the table
 * being a record rather than a source: every movement keeps the rate it
 * was entered with (section 2, principle 6), so deleting a row here
 * changes nothing that has already been computed. What it changes is
 * which rate the next movement is offered.
 */
class DeleteExchangeRate
{
    public function __construct(private readonly ActivityLogger $log) {}

    public function handle(ExchangeRate $rate): void
    {
        $departing = $this->log->departing($rate);

        $rate->delete();

        $this->log->record('deleted', $rate, $departing);
    }
}
