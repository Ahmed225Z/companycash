<?php

namespace App\Imports;

use App\Domain\Capital\Actions\DeleteCapitalMovement;
use App\Domain\Capital\Models\CapitalMovement;
use App\Domain\Expenses\Actions\DeleteExpense;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Income\Actions\DeleteIncome;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Payroll\Actions\ReopenPayroll;
use App\Domain\Payroll\Models\PayrollLine;
use App\Domain\Payroll\Models\PayrollSheet;
use App\Domain\Receivables\Actions\DeleteReceivable;
use App\Domain\Receivables\Models\Receivable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Take a whole import back (§11: "والمدير يقدر يلغي دفعة كاملة").
 *
 * All of it or none of it: a batch with one row in it that cannot go — a
 * receivable somebody has since paid, a month that has been closed —
 * stays whole, and says which. The money rows go to the trash, where
 * every deleted expense and collection goes; the clients the file
 * introduced stay, because somebody may have used them since.
 */
final readonly class CancelBatch
{
    public function __construct(
        private Batches $batches,
        private DeleteExpense $expenses,
        private DeleteIncome $income,
        private DeleteCapitalMovement $capital,
        private DeleteReceivable $receivables,
        private ReopenPayroll $payroll,
    ) {}

    /**
     * @return int how many rows went
     */
    public function handle(stdClass $batch, string $reason): int
    {
        return DB::transaction(function () use ($batch, $reason) {
            $id = (int) $batch->id;
            $gone = $this->payroll($id, $reason);

            foreach (Expense::query()->where('import_batch_id', $id)->get() as $expense) {
                $this->expenses->handle($expense, $reason);
                $gone++;
            }

            foreach (IncomeEntry::query()->where('import_batch_id', $id)->get() as $entry) {
                $this->income->handle($entry, $reason);
                $gone++;
            }

            foreach (CapitalMovement::query()->where('import_batch_id', $id)->get() as $movement) {
                $this->capital->handle($movement, $reason);
                $gone++;
            }

            foreach (Receivable::query()->where('import_batch_id', $id)->get() as $receivable) {
                $this->receivables->handle($receivable);
                $gone++;
            }

            $this->batches->cancelled($id);

            return $gone;
        });
    }

    /**
     * The lines, the expenses they filed, and the sheets left with
     * nobody on them.
     */
    private function payroll(int $id, string $reason): int
    {
        $lines = PayrollLine::query()->where('import_batch_id', $id)->get();

        foreach ($lines as $line) {
            $this->payroll->unpost($line->getKey(), $reason);
            $line->delete();
        }

        PayrollSheet::query()
            ->whereIn('id', $lines->pluck('payroll_sheet_id')->unique())
            ->whereDoesntHave('lines')
            ->delete();

        return $lines->count();
    }
}
