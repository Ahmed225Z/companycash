<?php

namespace App\Policies;

use App\Domain\Access\Enums\Ability;
use App\Domain\Income\Enums\IncomeStatus;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Periods\Models\PeriodLock;
use App\Models\User;

/**
 * The matrix applied to one collection — ExpensePolicy's reading, on the
 * other side of the ledger.
 *
 * Row 1 of §4 says "record income and expenses" in one breath and row 2
 * says "edit or delete a movement" in another, so a collection answers to
 * the same two abilities an expense does and to the same window: the
 * accountant edits what was collected in the last thirty days, measured
 * against the day the money arrived (`collected_at`) and not the day it
 * was typed in — the cash basis of §2's fifth principle.
 *
 * Erasing one for good is the manager's alone, said the way ExpensePolicy
 * says it: whoever may edit a movement of any age.
 */
class IncomeEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->allows(Ability::RecordEntry);
    }

    public function view(User $user, IncomeEntry $entry): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->allows(Ability::RecordEntry);
    }

    public function update(User $user, IncomeEntry $entry): bool
    {
        if (! $user->allows(Ability::ModifyEntry)) {
            return false;
        }

        // Closed months are the manager's, however recent (§15-6). The
        // reason the manager owes is asked for by the action.
        if (PeriodLock::covers($entry->collected_at) && ! $user->allows(Ability::UnlockPeriod)) {
            return false;
        }

        $days = $user->role?->modifyWindowDays();

        return $days === null
            || $entry->collected_at->startOfDay()->gte(now()->subDays($days)->startOfDay());
    }

    /**
     * Row 3: review and approve — a movement that is waiting, and not
     * one's own.
     *
     * The matrix ticks this row for the accountant, and the sentence
     * under it says an amount above the threshold waits for the manager.
     * Both are true only if the accountant approves what somebody else
     * filed: approving one's own is not an approval. Whoever sets the
     * threshold (row 8) is the person it waits for, so they approve any.
     */
    public function approve(User $user, IncomeEntry $entry): bool
    {
        if ($entry->status !== IncomeStatus::Draft || ! $user->allows(Ability::ApproveEntry)) {
            return false;
        }

        return $user->allows(Ability::ManageSettings)
            || ! in_array($user->getKey(), [$entry->created_by, $entry->updated_by], true);
    }

    public function delete(User $user, IncomeEntry $entry): bool
    {
        return $this->update($user, $entry);
    }

    public function restore(User $user, IncomeEntry $entry): bool
    {
        return $this->update($user, $entry);
    }

    public function forceDelete(User $user, IncomeEntry $entry): bool
    {
        return $user->allows(Ability::ModifyEntry)
            && $user->role?->modifyWindowDays() === null;
    }
}
