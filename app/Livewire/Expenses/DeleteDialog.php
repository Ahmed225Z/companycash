<?php

namespace App\Livewire\Expenses;

use App\Domain\Expenses\Actions\DeleteExpense;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Support\ActivityLogger;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The question asked before an expense is deleted.
 *
 * Deleting a category is a decision with branches under it; deleting an
 * expense is not. So this asks one question, and what it puts in front of
 * the reader first is the expense itself — the day, the category, the
 * figure — because "are you sure?" over a row somebody cannot see is not
 * a question anybody can answer.
 *
 * Nothing is erased. The delete is soft, the totals drop immediately, and
 * the table offers the way back for as long as the reader stays on it.
 */
class DeleteDialog extends Component
{
    public const DIALOG = 'expense-delete';

    public ?int $expenseId = null;

    /** Why, where the month is closed (P12.11). */
    public string $reason = '';

    #[On('expense-delete')]
    public function confirm(int $expense): void
    {
        $model = Expense::findOrFail($expense);

        $this->authorize('delete', $model);

        $this->expenseId = $model->getKey();
        $this->reason = '';
        $this->resetValidation();

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function delete(DeleteExpense $action): void
    {
        $expense = Expense::findOrFail($this->expenseId);

        $this->authorize('delete', $expense);

        $this->validate(['reason' => ['nullable', 'string', 'max:'.ActivityLogger::REASON_LIMIT]]);

        try {
            $action->handle($expense, $this->reason);
        } catch (PeriodException $exception) {
            $this->addError('reason', $exception->getMessage());

            return;
        }

        $this->expenseId = null;
        $this->reason = '';

        // Two events, two audiences: the figures anywhere on the page are
        // now wrong, and the table in particular is where the way back
        // belongs — see Table::deleted().
        $this->dispatch('expenses-changed');

        // No one-click undo over a closed month: coming back is an edit
        // of it too and needs its own reason, which the trash asks for.
        if (! PeriodGuard::asksReason($expense->spent_at)) {
            $this->dispatch('expense-deleted', expense: $expense->getKey());
        }

        $this->dispatch('dialog-close', name: self::DIALOG);
    }

    public function render(): View
    {
        $expense = $this->expenseId === null ? null : Expense::find($this->expenseId);

        return view('livewire.expenses.delete-dialog', [
            'expense' => $expense,
            'asksReason' => PeriodGuard::asksReason($expense?->spent_at),
            'category' => $expense === null
                ? null
                : ExpenseCategory::find($expense->expense_category_id),
        ]);
    }
}
