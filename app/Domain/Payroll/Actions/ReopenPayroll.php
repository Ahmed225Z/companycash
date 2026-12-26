<?php

namespace App\Domain\Payroll\Actions;

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Payroll\Models\PayrollSheet;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Take an approval back: the expenses it raised go to the trash, and the
 * advances it took are owed again.
 */
class ReopenPayroll
{
    public function __construct(
        private readonly PeriodGuard $periods,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @throws PeriodException
     */
    public function handle(PayrollSheet $sheet, ?string $reason = null): PayrollSheet
    {
        return DB::transaction(function () use ($sheet, $reason) {
            foreach ($sheet->lines()->get() as $line) {
                $this->unpost($line->getKey(), $reason);
            }

            $sheet->fill(['status' => ApprovalStatus::Draft, 'approved_by' => null, 'approved_at' => null]);

            $changes = $this->log->pendingChanges($sheet);

            $sheet->save();

            if ($changes !== []) {
                $this->log->record('updated', $sheet, $changes, $reason);
            }

            return $sheet;
        });
    }

    /**
     * @throws PeriodException
     */
    public function unpost(int $line, ?string $reason = null): void
    {
        foreach (Expense::query()->where('payroll_line_id', $line)->get() as $expense) {
            // An advance is somebody's money already handed over: it is
            // let go of and not deleted.
            if ($expense->system_source === null) {
                $expense->forceFill(['payroll_line_id' => null])->save();

                continue;
            }

            $this->periods->check($reason, $expense->spent_at);

            $departing = $this->log->departing($expense);

            $expense->delete();

            $this->log->record('deleted', $expense, $departing, $reason);
        }
    }
}
