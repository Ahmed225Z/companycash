<?php

namespace App\Livewire\Expenses;

use App\Domain\Expenses\Actions\DeleteExpense;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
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

    #[On('expense-delete')]
    public function confirm(int $expense): void
    {
        $this->expenseId = Expense::findOrFail($expense)->getKey();

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function delete(DeleteExpense $action): void
    {
        $expense = Expense::findOrFail($this->expenseId);

        $action->handle($expense);

        $this->expenseId = null;

        // Two events, two audiences: the figures anywhere on the page are
        // now wrong, and the table in particular is where the way back
        // belongs — see Table::deleted().
        $this->dispatch('expenses-changed');
        $this->dispatch('expense-deleted', expense: $expense->getKey());
        $this->dispatch('dialog-close', name: self::DIALOG);
    }

    public function render(): View
    {
        $expense = $this->expenseId === null ? null : Expense::find($this->expenseId);

        return view('livewire.expenses.delete-dialog', [
            'expense' => $expense,
            'category' => $expense === null
                ? null
                : ExpenseCategory::find($expense->expense_category_id),
        ]);
    }
}
