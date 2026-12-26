<?php

namespace App\Domain\Receivables\Actions;

use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Receivables\Enums\ReceivableStatus;
use App\Domain\Receivables\Exceptions\ReceivableException;
use App\Domain\Receivables\Models\Receivable;
use App\Support\ActivityLogger;

class DeleteReceivable
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws ReceivableException
     */
    public function handle(Receivable $receivable): void
    {
        // The trashed ones count: a restore would bring back a payment
        // against something that is not there.
        $payments = IncomeEntry::withTrashed()->where('receivable_id', $receivable->getKey())->count();

        if ($payments > 0) {
            throw ReceivableException::hasPayments($receivable, $payments);
        }

        if ($receivable->status === ReceivableStatus::BadDebt) {
            throw ReceivableException::closed();
        }

        $departing = $this->log->departing($receivable);

        $receivable->delete();

        $this->log->record('deleted', $receivable, $departing);
    }
}
