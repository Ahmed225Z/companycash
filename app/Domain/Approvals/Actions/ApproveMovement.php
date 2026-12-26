<?php

namespace App\Domain\Approvals\Actions;

use App\Domain\Approvals\Contracts\Approvable;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Services\Approval;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Lets a waiting movement into the reports (§4 row 3, §15-5).
 *
 * The figures are not worked out again: what is being approved is the
 * movement as it was filed. Who and when are on the row and in the trail.
 * Approving twice is approving once.
 */
class ApproveMovement
{
    public function __construct(
        private readonly PeriodGuard $periods,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @throws PeriodException
     */
    public function handle(Model&Approvable $movement, ?string $reason = null): Model&Approvable
    {
        if ($movement->getAttribute('status') === ApprovalStatus::Approved) {
            return $movement;
        }

        $this->periods->check($reason, $movement->approvalDate());

        Approval::stamp($movement);

        $changes = $this->log->pendingChanges($movement);

        $movement->save();

        $this->log->record('updated', $movement, $changes, $reason);

        return $movement;
    }
}
