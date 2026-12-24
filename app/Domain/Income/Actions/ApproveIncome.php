<?php

namespace App\Domain\Income\Actions;

use App\Domain\Income\Enums\IncomeStatus;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Support\ActivityLogger;

/**
 * Lets a waiting collection into the reports (§4 row 3, §15-5).
 *
 * The figures are not worked out again: what is being approved is the
 * movement as it was filed. Who approved it and when is the line in the
 * trail. Approving twice is approving once.
 */
class ApproveIncome
{
    public function __construct(
        private readonly PeriodGuard $periods,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @throws PeriodException
     */
    public function handle(IncomeEntry $entry, ?string $reason = null): IncomeEntry
    {
        if ($entry->status === IncomeStatus::Approved) {
            return $entry;
        }

        $this->periods->check($reason, $entry->collected_at);

        $entry->status = IncomeStatus::Approved;

        $changes = $this->log->pendingChanges($entry);

        $entry->save();

        $this->log->record('updated', $entry, $changes, $reason);

        return $entry;
    }
}
