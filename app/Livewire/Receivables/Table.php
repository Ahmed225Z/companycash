<?php

namespace App\Livewire\Receivables;

use App\Domain\Access\Enums\Ability;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Receivables\Actions\DeleteReceivable;
use App\Domain\Receivables\Actions\SaveReceivable;
use App\Domain\Receivables\Actions\UndoWriteOff;
use App\Domain\Receivables\Actions\WriteOffReceivable;
use App\Domain\Receivables\Enums\ReceivableStatus;
use App\Domain\Receivables\Exceptions\ReceivableException;
use App\Domain\Receivables\Models\Receivable;
use App\Domain\Receivables\Services\ReceivableLedger;
use App\Domain\Treasury\Exceptions\MissingRate;
use App\Domain\Treasury\Models\ExchangeRate;
use App\Livewire\Concerns\Toasts;
use App\Support\Format;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * «مستحقات العملاء» (§7): what was agreed and has not arrived.
 */
class Table extends Component
{
    use Toasts;
    use WithPagination;

    public const DIALOG = 'receivable-form';

    private const PER_PAGE = 20;

    #[Url(except: 'open')]
    public string $status = 'open';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?int $receivableId = null;

    public string $client_id = '';

    public string $service_id = '';

    public string $description = '';

    public string $due_at = '';

    public ?string $amount = null;

    public string $currency = '';

    public ?string $fx_rate = null;

    public function mount(): void
    {
        $this->authorize(Ability::RecordEntry->value);
    }

    #[On('income-changed')]
    public function reread(): void
    {
        //
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->blank();
        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function edit(int $receivable): void
    {
        $model = Receivable::findOrFail($receivable);

        $this->blank();
        $this->receivableId = $model->getKey();
        $this->client_id = (string) $model->client_id;
        $this->service_id = (string) $model->service_id;
        $this->description = $model->description;
        $this->due_at = $model->due_at->toDateString();
        $this->amount = (string) $model->amount;
        $this->currency = $model->currency;
        $this->fx_rate = $model->currency === ExchangeRate::base() ? null : (string) $model->fx_rate;

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function updatedCurrency(): void
    {
        $this->fx_rate = $this->currency === ExchangeRate::base()
            ? null
            : ExchangeRate::latestFor($this->currency)?->rate;
    }

    public function save(SaveReceivable $save): void
    {
        $this->authorize(Ability::RecordEntry->value);

        $data = $this->validate();

        try {
            $save->handle($data, $this->receivableId === null ? null : Receivable::findOrFail($this->receivableId));
        } catch (ReceivableException|MissingRate $exception) {
            $this->addError('amount', $exception->getMessage());

            return;
        }

        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->toast(__('receivables.messages.saved'));
        $this->blank();
    }

    public function remove(int $receivable, DeleteReceivable $delete): void
    {
        $this->authorize(Ability::RecordEntry->value);

        try {
            $delete->handle(Receivable::findOrFail($receivable));
        } catch (ReceivableException $exception) {
            $this->toast($exception->getMessage(), 'danger');

            return;
        }

        $this->toast(__('receivables.messages.deleted'));
    }

    /**
     * The general manager's button alone (§7).
     */
    public function writeOff(int $receivable, WriteOffReceivable $write): void
    {
        $this->authorize(Ability::ManageSettings->value);

        try {
            $write->handle(Receivable::with('client')->findOrFail($receivable));
        } catch (ReceivableException|ExpenseException $exception) {
            $this->toast($exception->getMessage(), 'danger');

            return;
        }

        $this->dispatch('expenses-changed');
        $this->toast(__('receivables.messages.written_off'));
    }

    public function undoWriteOff(int $receivable, UndoWriteOff $undo): void
    {
        $this->authorize(Ability::ManageSettings->value);

        try {
            $undo->handle(Receivable::findOrFail($receivable));
        } catch (ReceivableException|PeriodException $exception) {
            $this->toast($exception->getMessage(), 'danger');

            return;
        }

        $this->dispatch('expenses-changed');
        $this->toast(__('receivables.messages.undone'));
    }

    public function render(ReceivableLedger $ledger): View
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';
        $aging = $ledger->aging();
        $days = (int) Settings::asOf('alert_overdue_days', today());

        return view('livewire.receivables.table', [
            'receivables' => Receivable::query()
                ->when(ReceivableStatus::tryFrom($this->status) !== null, fn ($query) => $query->where('status', $this->status))
                ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->where('description', 'like', $like)
                    ->orWhereHas('client', fn ($client) => $client->where('name', 'like', $like)->orWhere('company', 'like', $like))))
                ->with(['client', 'service'])
                ->orderBy('due_at')
                ->orderBy('id')
                ->paginate(self::PER_PAGE),
            'ages' => array_combine(
                ['not_due', ...ReceivableLedger::AGES],
                array_map(fn (string $age) => Money::sum(array_column($aging, $age)), ['not_due', ...ReceivableLedger::AGES]),
            ),
            'overdue' => $ledger->overdue($days),
            'days' => $days,
            'statuses' => ReceivableStatus::options(),
            'mayWriteOff' => auth()->user()->allows(Ability::ManageSettings),
            'clients' => Client::query()->real()->ordered()->pluck('name', 'id')->all(),
            'services' => Service::options($this->service_id === '' ? null : (int) $this->service_id),
            'currencies' => Format::currencyOptions(),
            'base' => ExchangeRate::base(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'client_id' => ['required', Rule::exists('clients', 'id')],
            'service_id' => ['nullable', Rule::exists('services', 'id')],
            'description' => ['required', 'string', 'max:255'],
            'due_at' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'currency' => ['required', Rule::in(array_keys(Format::currencyOptions()))],
            'fx_rate' => ['nullable', 'required_unless:currency,'.ExchangeRate::base(), 'numeric', 'gt:0', 'max:99999999.9999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'client_id' => __('income.fields.client'),
            'service_id' => __('income.fields.service'),
            'description' => __('income.fields.description'),
            'due_at' => __('receivables.fields.due_at'),
            'amount' => __('receivables.fields.amount'),
            'currency' => __('income.fields.currency'),
            'fx_rate' => __('income.fields.fx_rate'),
        ];
    }

    private function blank(): void
    {
        $this->reset(['receivableId', 'client_id', 'service_id', 'description', 'amount', 'fx_rate']);
        $this->due_at = today()->toDateString();
        $this->currency = ExchangeRate::base();
        $this->resetValidation();
    }
}
