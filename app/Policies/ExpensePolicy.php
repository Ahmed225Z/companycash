<?php

namespace App\Policies;

use App\Domain\Access\Enums\Ability;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Periods\Models\PeriodLock;
use App\Models\User;

/**
 * The matrix applied to one movement.
 *
 * Row 2 of §4 is the only cell in the table that cannot be answered by a
 * permission alone: the manager may edit any movement, and the office manager
 * may edit "movements of the last thirty days". So the ability settles
 * whether this person edits at all, and the window settles whether this
 * particular row is still open to them.
 *
 * The window is measured against the day the money moved (`spent_at`) and
 * not against when the row was typed in. That is what the sentence in the
 * document means, and it is the one that makes accounting sense: a
 * receipt entered today for last March is last March's movement, and
 * March is what the reports have already said.
 *
 * A movement the system raised itself is nobody's to edit, whatever the
 * matrix says: the figure belongs to the decision that produced it — a
 * receivable written off, a payroll run — and the way to change it is to
 * change that decision (§3-6). Answering that here rather than in each
 * screen is what keeps the buttons and the actions agreeing: every screen
 * already asks the policy, and UpdateExpense and DeleteExpense refuse the
 * same row behind them.
 *
 * Erasing a movement for good is the manager's alone. The trash is a way
 * back from a mistake (P6.7), and emptying it is not an edit — it is the
 * end of the only record that the row ever existed.
 */
class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->allows(Ability::RecordEntry);
    }

    public function view(User $user, Expense $expense): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->allows(Ability::RecordEntry);
    }

    public function update(User $user, Expense $expense): bool
    {
        if ($expense->isSystemOwned()) {
            return false;
        }

        if (! $user->allows(Ability::ModifyEntry)) {
            return false;
        }

        // Closed months are the manager's, however recent (§15-6). The
        // reason the manager owes is asked for by the action.
        if (PeriodLock::covers($expense->spent_at) && ! $user->allows(Ability::UnlockPeriod)) {
            return false;
        }

        $days = $user->role?->modifyWindowDays();

        return $days === null
            || $expense->spent_at->startOfDay()->gte(now()->subDays($days)->startOfDay());
    }

    /**
     * Row 3, the same reading as a collection's (HasApproval).
     */
    public function approve(User $user, Expense $expense): bool
    {
        return $expense->mayBeApprovedBy($user);
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $this->update($user, $expense);
    }

    public function restore(User $user, Expense $expense): bool
    {
        return $this->update($user, $expense);
    }

    public function forceDelete(User $user, Expense $expense): bool
    {
        if ($expense->isSystemOwned()) {
            return false;
        }

        // Row 2 without its window: whoever may edit a movement of any
        // age is the only one who may end its record. Said that way
        // rather than by naming the manager, so the answer keeps coming
        // from the matrix and not from a role spelled out in a policy.
        return $user->allows(Ability::ModifyEntry)
            && $user->role?->modifyWindowDays() === null;
    }
}
