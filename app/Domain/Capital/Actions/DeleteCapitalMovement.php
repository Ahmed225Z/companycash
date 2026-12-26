<?php

namespace App\Domain\Capital\Actions;

use App\Domain\Capital\Models\CapitalMovement;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Support\ActivityLogger;

/**
 * Take a capital movement out. The trail keeps every value it held.
 */
class DeleteCapitalMovement
{
    public function __construct(
        private readonly ActivityLogger $log,
        private readonly PeriodGuard $periods,
    ) {}

    /**
     * @throws PeriodException
     */
    public function handle(CapitalMovement $movement, ?string $reason = null): void
    {
        $this->periods->check($reason, $movement->moved_at);

        $departing = $this->log->departing($movement);

        $movement->delete();

        $this->log->record('deleted', $movement, $departing, $reason);
    }
}
