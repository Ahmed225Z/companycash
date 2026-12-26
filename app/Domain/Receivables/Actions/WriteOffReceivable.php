<?php

namespace App\Domain\Receivables\Actions;

use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Enums\SystemSource;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Services\KnownCategories;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Receivables\Enums\ReceivableStatus;
use App\Domain\Receivables\Exceptions\ReceivableException;
use App\Domain\Receivables\Models\Receivable;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * «اعتبار دين معدوم» (§7): close the receivable and raise the expense.
 *
 * What is written off is what is still owed, in pounds, on the day of
 * the decision. The first half of the debt may have been collected, and
 * that half was income.
 */
class WriteOffReceivable
{
    public function __construct(
        private readonly CreateExpense $expenses,
        private readonly KnownCategories $categories,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @throws ReceivableException|ExpenseException|PeriodException
     */
    public function handle(Receivable $receivable): Receivable
    {
        if ($receivable->status !== ReceivableStatus::Open || ! Money::isPositive($receivable->remaining())) {
            throw ReceivableException::closed();
        }

        return DB::transaction(function () use ($receivable) {
            $expense = $this->expenses->handle([
                'expense_category_id' => $this->categories->badDebts()->getKey(),
                'title' => $receivable->client->name.' — '.$receivable->description,
                'beneficiary' => $receivable->client->name,
                'amount' => $receivable->remaining(),
                'spent_at' => today()->toDateString(),
                'system_source' => SystemSource::BadDebt,
                // The original figure and its currency, which §7 asks for.
                'notes' => __('receivables.bad_debt_note', [
                    'amount' => money($receivable->amount, $receivable->currency),
                    'date' => $receivable->due_at->toDateString(),
                ]),
            ])->expense;

            $receivable->fill([
                'status' => ReceivableStatus::BadDebt,
                'written_off_at' => today(),
                'bad_debt_expense_id' => $expense->getKey(),
            ]);

            $changes = $this->log->pendingChanges($receivable);

            $receivable->save();

            $this->log->record('updated', $receivable, $changes);

            return $receivable;
        });
    }
}
