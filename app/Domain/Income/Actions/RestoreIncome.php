<?php

namespace App\Domain\Income\Actions;

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Services\Approval;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Models\PeriodLock;
use App\Domain\Periods\Services\PeriodGuard;
use App\Support\ActivityLogger;

/**
 * Brings a collection back from the trash, figures and lines as they were.
 *
 * Nothing is worked out again. The figures on the row are the ones filed
 * with the rates of the collection's day (§15-4), and a restore is the
 * same movement coming back, not a new one being recorded. Nor is there
 * anything to wait for, the way a restored expense waits for its
 * category: the client, the service and the kinds of cost cannot leave
 * while a movement — the trash included — still points at them
 * (App\Support\References).
 */
class RestoreIncome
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

        // A closed month holds no figure still undecided: the manager
        // bringing one back into it, with a reason, has decided it — the
        // same reading as Approval::file.
        if ($entry->status === ApprovalStatus::Draft && PeriodLock::covers($entry->collected_at)) {
            Approval::stamp($entry);
        }

        $entry->restore();

        $this->log->record('restored', $entry, $this->log->arriving($entry), $reason);

        return $entry;
    }
}
