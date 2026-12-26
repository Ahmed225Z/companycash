<?php

namespace App\Livewire\Income;

use App\Domain\Approvals\Actions\ApproveMovement;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Catalog\Models\Service;
use App\Domain\Income\Actions\DeleteIncome;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Domain\Treasury\Models\ExchangeRate;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The collections, newest first, a page at a time (P12.10).
 *
 * Every figure on a row is one the engine stored — the amount in the
 * currency it was paid in, the same in pounds, and the net — and the
 * totals over the table are sums of those columns. Nothing here works a
 * figure out: that is §2's second principle, and it is what keeps this
 * list agreeing with every report that will be written on top of it.
 *
 * The edit and the delete are drawn per row from the policy, so the
 * office manager's thirty-day window shows as a row without the buttons
 * rather than as a button that refuses.
 *
 * A movement waiting for approval is on the list with a badge and in none
 * of the totals (§15-5): the line over the table counts what the reports
 * count, and says beside it how much is waiting.
 */
class Table extends Component
{
    use WithPagination;

    public const PER_PAGE = 20;

    /** The dialog that asks why, before a delete in a closed month. */
    public const DELETE_DIALOG = 'income-delete';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $service = '';

    #[Url(except: '')]
    public string $status = '';

    /** The movement the open dialog is about to delete. */
    public ?int $deleting = null;

    public string $reason = '';

    public function mount(): void
    {
        $this->authorize('viewAny', IncomeEntry::class);
    }

    #[On('income-changed')]
    public function refresh(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedService(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('create', IncomeEntry::class);

        $this->dispatch('income-create');
    }

    public function edit(int $entry): void
    {
        $model = IncomeEntry::findOrFail($entry);

        $this->authorize('update', $model);

        $this->dispatch('income-edit', entry: $model->getKey());
    }

    public function remove(int $entry, DeleteIncome $action): void
    {
        $model = IncomeEntry::findOrFail($entry);

        $this->authorize('delete', $model);

        // A closed month asks why first (P12.11).
        if (PeriodGuard::asksReason($model->collected_at)) {
            $this->deleting = $model->getKey();
            $this->reason = '';
            $this->resetValidation();
            $this->dispatch('dialog-open', name: self::DELETE_DIALOG);

            return;
        }

        $action->handle($model);

        $this->dispatch('toast', message: __('income.messages.deleted'), variant: 'success');
    }

    /**
     * The delete the dialog was opened for, now that it has a reason.
     */
    public function removeWithReason(DeleteIncome $action): void
    {
        $model = IncomeEntry::findOrFail($this->deleting);

        $this->authorize('delete', $model);

        $this->validate(['reason' => ['nullable', 'string', 'max:'.ActivityLogger::REASON_LIMIT]]);

        try {
            $action->handle($model, $this->reason);
        } catch (PeriodException $exception) {
            $this->addError('reason', $exception->getMessage());

            return;
        }

        $this->deleting = null;
        $this->reason = '';

        $this->dispatch('dialog-close', name: self::DELETE_DIALOG);
        $this->dispatch('toast', message: __('income.messages.deleted'), variant: 'success');
    }

    public function approve(int $entry, ApproveMovement $action): void
    {
        $model = IncomeEntry::findOrFail($entry);

        $this->authorize('approve', $model);

        try {
            $action->handle($model);
        } catch (PeriodException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), variant: 'danger');

            return;
        }

        $this->dispatch('toast', message: __('income.messages.approved', [
            'net' => money($model->net_egp),
        ]), variant: 'success');
    }

    public function render(): View
    {
        $query = $this->filtered();

        // One question for the three sums, over everything the filters
        // match and not only the page on screen — and only what has been
        // approved, which is what every report will add up.
        $totals = (clone $query)
            ->approved()
            ->toBase()
            ->selectRaw('coalesce(sum(amount_egp), 0) as amount, coalesce(sum(direct_cost_egp), 0) as costs, coalesce(sum(net_egp), 0) as net')
            ->first();

        return view('livewire.income.table', [
            'entries' => $query
                ->with(['client', 'service', 'account'])
                ->orderByDesc('collected_at')
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE),
            'totals' => $totals,
            'waiting' => (clone $query)
                ->waiting()
                ->toBase()
                ->selectRaw('count(*) as entries, coalesce(sum(amount_egp), 0) as amount')
                ->first(),
            'statuses' => ApprovalStatus::options(),
            'services' => Service::options(),
            'base' => ExchangeRate::base(),
        ]);
    }

    /**
     * @return Builder<IncomeEntry>
     */
    private function filtered(): Builder
    {
        $needle = trim($this->search);
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $needle).'%';

        return IncomeEntry::query()
            ->when($needle !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('description', 'like', $like)
                ->orWhereHas('client', fn (Builder $client) => $client
                    ->where('name', 'like', $like)
                    ->orWhere('company', 'like', $like))
            ))
            ->when($this->service !== '', fn (Builder $query) => $query->where('service_id', (int) $this->service))
            ->when(
                ApprovalStatus::tryFrom($this->status) !== null,
                fn (Builder $query) => $query->where('status', $this->status),
            );
    }
}
