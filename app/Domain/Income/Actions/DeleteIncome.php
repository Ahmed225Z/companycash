<?php

namespace App\Domain\Income\Actions;

use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Support\ActivityLogger;

/**
 * Sends a collection to the trash, with its cost lines still on it.
 *
 * The figures drop out of every total at once — a soft delete is
 * invisible to every query the reports are written with — and the row
 * stays where the trash can bring it back from (P12.10, the user's own
 * choice: a collection is treated like an expense).
 */
class DeleteIncome
{
    public function __construct(
        private readonly ActivityLogger $log,
        private readonly PeriodGuard $periods,
    ) {}

    /**
     * @throws PeriodException where the month is closed and no reason was given
     */
    public function handle(IncomeEntry $entry, ?string $reason = null): IncomeEntry
    {
        $this->periods->check($reason, $entry->collected_at);

        // Read before the delete: the line keeps the record as it stood,
        // which is the only copy a reader has once it is erased for good.
        $values = $this->log->departing($entry);

        $entry->delete();

        $this->log->record('deleted', $entry, $values, $reason);

        return $entry;
    }
}
