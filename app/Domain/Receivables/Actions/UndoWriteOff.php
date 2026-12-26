<?php

namespace App\Domain\Receivables\Actions;

use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Domain\Receivables\Enums\ReceivableStatus;
use App\Domain\Receivables\Exceptions\ReceivableException;
use App\Domain\Receivables\Models\Receivable;
use App\Domain\Receivables\Services\ReceivableLedger;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Take a write-off back: the wrong debt was written off.
 *
 * Not what happens when the client pays after all — that is ordinary
 * income, and the expense stays in the month it was decided in (§7). This
 * is the mistake, so the expense goes and the debt is owed again.
 */
class UndoWriteOff
{
    public function __construct(
        private readonly PeriodGuard $periods,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @throws ReceivableException|PeriodException
     */
    public function handle(Receivable $receivable): Receivable
    {
        if ($receivable->status !== ReceivableStatus::BadDebt) {
            throw ReceivableException::closed();
        }

        return DB::transaction(function () use ($receivable) {
            $expense = $receivable->badDebt;

            if ($expense !== null) {
                $this->periods->check(null, $expense->spent_at);

                $departing = $this->log->departing($expense);
                $expense->delete();
                $this->log->record('deleted', $expense, $departing);
            }

            $receivable->fill([
                'status' => ReceivableStatus::Open,
                'written_off_at' => null,
                'bad_debt_expense_id' => null,
            ]);

            $changes = $this->log->pendingChanges($receivable);
            $receivable->save();
            $this->log->record('updated', $receivable, $changes);

            ReceivableLedger::recount($receivable->getKey());

            return $receivable->refresh();
        });
    }
}
