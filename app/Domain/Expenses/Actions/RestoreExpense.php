<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Services\Approval;
use App\Domain\Expenses\DTOs\ExpenseSaveResult;
use App\Domain\Expenses\Exceptions\TrashException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\LimitChecker;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Models\PeriodLock;
use App\Domain\Periods\Services\PeriodGuard;
use App\Support\ActivityLogger;

/**
 * Brings an expense back from the trash.
 *
 * The money counts again from that moment, so the limits are re-read: a
 * restore can put a category back over its ceiling.
 *
 * Not while the category it is filed under is itself in the trash: the
 * expense would come back counting towards a total nobody can see, and
 * the breakdowns — which read through the categories — would disagree
 * with the grand total. The category comes back first.
 */
class RestoreExpense
{
    public function __construct(
        private readonly LimitChecker $limits,
        private readonly ActivityLogger $log,
        private readonly PeriodGuard $periods,
    ) {}

    /**
     * @throws TrashException
     * @throws PeriodException where the month is closed and no reason was given
     */
    public function handle(Expense $expense, ?string $reason = null): ExpenseSaveResult
    {
        $category = ExpenseCategory::withTrashed()->find($expense->expense_category_id);

        if ($category === null || $category->trashed()) {
            throw TrashException::categoryTrashed();
        }

        // Deleted by the screen that made it, and made again by it: back
        // from here it would be counted twice.
        if ($expense->approvedElsewhere()) {
            throw TrashException::systemOwned();
        }

        $this->periods->check($reason, $expense->spent_at);

        // A closed month never holds a draft: the general manager bringing
        // one back into it, with a reason, has decided it.
        if ($expense->status === ApprovalStatus::Draft && PeriodLock::covers($expense->spent_at)) {
            Approval::stamp($expense);
        }

        $expense->restore();

        $this->log->record('restored', $expense, $this->log->arriving($expense), $reason);

        return new ExpenseSaveResult(
            expense: $expense,
            warnings: $this->limits->warningsFor($category, $expense->spent_at),
        );
    }
}
