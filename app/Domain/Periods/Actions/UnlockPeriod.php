<?php

namespace App\Domain\Periods\Actions;

use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Models\PeriodLock;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Opens a closed month again (§4 row 4, the manager's alone).
 *
 * With a reason, like any edit inside it. Without that, opening the
 * month, editing freely and closing it again would be the way around the
 * mandatory reason, and nothing in the trail would say it had happened.
 */
class UnlockPeriod
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws PeriodException
     */
    public function handle(PeriodLock $lock, string $reason): void
    {
        if (trim($reason) === '') {
            throw PeriodException::reasonRequired($lock->month);
        }

        DB::transaction(function () use ($lock, $reason) {
            $values = $this->log->departing($lock);

            $lock->mark(false);
            $lock->delete();

            $this->log->record('deleted', $lock, $values, $reason);
        });
    }
}
