<?php

namespace App\Livewire\Approvals;

use App\Domain\Access\Enums\Ability;
use App\Domain\Approvals\Actions\ApproveMovement;
use App\Domain\Approvals\Contracts\Approvable;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Periods\Exceptions\PeriodException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * What is waiting for the person signed in, on both sides of the ledger.
 *
 * Only what they may approve: an office manager's own movement is not in
 * their list and is in the general manager's (§15-10), so the screen says
 * how many of theirs are waiting on somebody else instead.
 */
class Queue extends Component
{
    use WithPagination;

    private const PER_PAGE = 25;

    #[On('income-changed')]
    #[On('expenses-changed')]
    public function reread(): void
    {
        //
    }

    public function approveIncome(int $entry, ApproveMovement $approve): void
    {
        $this->approve(IncomeEntry::findOrFail($entry), $approve);
    }

    public function approveExpense(int $expense, ApproveMovement $approve): void
    {
        $this->approve(Expense::findOrFail($expense), $approve);

        $this->dispatch('expenses-changed');
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('livewire.approvals.queue', [
            'income' => IncomeEntry::query()
                ->approvableBy($user)
                ->with(['client', 'service', 'creator'])
                ->orderBy('collected_at')
                ->orderBy('id')
                ->paginate(self::PER_PAGE, pageName: 'income'),
            'expenses' => Expense::query()
                ->approvableBy($user)
                ->with(['category', 'account', 'creator'])
                ->orderBy('spent_at')
                ->orderBy('id')
                ->paginate(self::PER_PAGE, pageName: 'expenses'),
            'elsewhere' => $user->allows(Ability::ManageSettings)
                ? 0
                : $this->mine(IncomeEntry::query()) + $this->mine(Expense::query()),
        ]);
    }

    private function approve(Model&Approvable $movement, ApproveMovement $approve): void
    {
        $this->authorize('approve', $movement);

        try {
            $approve->handle($movement);
        } catch (PeriodException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), variant: 'danger');

            return;
        }

        $this->dispatch('toast', message: __('approvals.approved', [
            'amount' => money($movement->approvalAmount()),
        ]), variant: 'success');
    }

    /**
     * Waiting, and not this person's to approve because it is theirs.
     */
    private function mine(Builder $query): int
    {
        return $query->waiting()
            ->where(fn (Builder $query) => $query
                ->where('created_by', auth()->id())
                ->orWhere('updated_by', auth()->id()))
            ->count();
    }
}
