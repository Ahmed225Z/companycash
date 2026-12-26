<?php

namespace App\Livewire\Imports;

use App\Domain\Access\Enums\Ability;
use App\Imports\Batches;
use App\Imports\CancelBatch;
use App\Livewire\Concerns\Toasts;
use App\Support\ActivityLogger;
use App\Support\Format;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use PDOException;
use RuntimeException;

/**
 * Every file that came in, and the way back out of one (§11).
 *
 * The general manager's: cancelling a batch deletes months at a time.
 */
class History extends Component
{
    use Toasts;
    use WithPagination;

    public const DIALOG = 'batch-cancel';

    private const PER_PAGE = 10;

    public ?int $cancelling = null;

    public string $reason = '';

    public function mount(): void
    {
        $this->authorize(Ability::ManageSettings->value);
    }

    #[On('import-finished')]
    public function reread(): void
    {
        $this->resetPage();
    }

    public function confirmCancel(int $batch): void
    {
        $this->cancelling = $batch;
        $this->reason = '';
        $this->resetValidation();
        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function cancel(Batches $batches, CancelBatch $cancel): void
    {
        $this->authorize(Ability::ManageSettings->value);

        $this->validate(
            ['reason' => ['required', 'string', 'max:'.ActivityLogger::REASON_LIMIT]],
            attributes: ['reason' => __('imports.batches.reason')],
        );

        $batch = $batches->readable((int) $this->cancelling);

        abort_if($batch === null || $batch->status !== 'imported', 404);

        try {
            $gone = $cancel->handle($batch, $this->reason);
        } catch (PDOException $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            $this->addError('reason', $exception->getMessage());

            return;
        }

        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->dispatch('expenses-changed');
        $this->toast(__('imports.batches.gone', ['count' => Format::number($gone)]));
        $this->reset(['cancelling', 'reason']);
    }

    public function render(Batches $batches): View
    {
        return view('livewire.imports.history', ['batches' => $batches->imported(self::PER_PAGE)]);
    }
}
