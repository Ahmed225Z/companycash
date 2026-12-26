<?php

namespace App\Livewire\Capital;

use App\Domain\Access\Enums\Ability;
use App\Domain\Capital\Actions\DeleteCapitalMovement;
use App\Domain\Capital\Actions\SaveCapitalMovement;
use App\Domain\Capital\Enums\CapitalType;
use App\Domain\Capital\Exceptions\CapitalException;
use App\Domain\Capital\Models\CapitalMovement;
use App\Domain\Capital\Services\NetPosition;
use App\Domain\Organization\Models\Department;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Domain\Treasury\Exceptions\MissingRate;
use App\Domain\Treasury\Models\Account;
use App\Domain\Treasury\Models\ExchangeRate;
use App\Livewire\Concerns\Toasts;
use App\Support\ActivityLogger;
use App\Support\Format;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * §8 in one list: the owners' money in and out, and the assets.
 *
 * The general manager's alone, like the import template that fills it.
 */
class Movements extends Component
{
    use Toasts;
    use WithPagination;

    public const DIALOG = 'capital-form';

    public const DELETE_DIALOG = 'capital-delete';

    private const PER_PAGE = 20;

    #[Url(except: '')]
    public string $filter = '';

    public ?int $movementId = null;

    public ?int $deleting = null;

    public string $type = '';

    public string $moved_at = '';

    public string $party = '';

    public string $description = '';

    public ?string $amount = null;

    public string $currency = '';

    public ?string $fx_rate = null;

    public string $department_id = '';

    public string $account_id = '';

    public string $reason = '';

    public function mount(): void
    {
        $this->authorize(Ability::ManageSettings->value);
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->blank();
        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function edit(int $movement): void
    {
        $model = CapitalMovement::findOrFail($movement);

        $this->blank();
        $this->movementId = $model->getKey();
        $this->type = $model->type->value;
        $this->moved_at = $model->moved_at->toDateString();
        $this->party = (string) $model->party;
        $this->description = $model->description;
        $this->amount = (string) $model->amount;
        $this->currency = $model->currency;
        $this->fx_rate = $model->currency === ExchangeRate::base() ? null : (string) $model->fx_rate;
        $this->department_id = (string) $model->department_id;
        $this->account_id = (string) $model->account_id;

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function updatedCurrency(): void
    {
        $this->fx_rate = $this->currency === ExchangeRate::base()
            ? null
            : ExchangeRate::latestFor($this->currency, $this->moved_at ?: null)?->rate;
    }

    public function save(SaveCapitalMovement $save): void
    {
        $this->authorize(Ability::ManageSettings->value);

        $data = $this->validate();

        try {
            $save->handle(
                $data,
                $this->movementId === null ? null : CapitalMovement::findOrFail($this->movementId),
                $this->reason,
            );
        } catch (PeriodException $exception) {
            $this->addError('reason', $exception->getMessage());

            return;
        } catch (CapitalException|MissingRate $exception) {
            $this->addError('amount', $exception->getMessage());

            return;
        }

        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->toast(__('capital.messages.saved'));
        $this->blank();
    }

    public function remove(int $movement): void
    {
        $this->blank();
        $this->deleting = $movement;
        $this->dispatch('dialog-open', name: self::DELETE_DIALOG);
    }

    public function confirmRemove(DeleteCapitalMovement $delete): void
    {
        $this->authorize(Ability::ManageSettings->value);

        try {
            $delete->handle(CapitalMovement::findOrFail($this->deleting), $this->reason);
        } catch (PeriodException $exception) {
            $this->addError('reason', $exception->getMessage());

            return;
        }

        $this->dispatch('dialog-close', name: self::DELETE_DIALOG);
        $this->toast(__('capital.messages.deleted'));
        $this->blank();
    }

    public function render(NetPosition $position): View
    {
        $type = CapitalType::tryFrom($this->filter);
        $stored = $this->movementId === null && $this->deleting === null
            ? null
            : CapitalMovement::find($this->movementId ?? $this->deleting);

        return view('livewire.capital.movements', [
            'movements' => CapitalMovement::query()
                ->when($type !== null, fn ($query) => $query->where('type', $type))
                ->with(['account', 'department'])
                ->orderByDesc('moved_at')
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE),
            'position' => $position->on(),
            'types' => CapitalType::options(),
            'isAsset' => CapitalType::tryFrom($this->type)?->isAsset() ?? false,
            'base' => ExchangeRate::base(),
            'currencies' => Format::currencyOptions(),
            'accounts' => Account::options($this->account_id === '' ? null : (int) $this->account_id),
            'departments' => Department::query()->ordered()->get()->mapWithKeys(fn (Department $one) => [$one->getKey() => $one->name])->all(),
            'asksReason' => PeriodGuard::asksReason($stored?->moved_at, $this->moved_at ?: null),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(CapitalType::class)],
            'moved_at' => ['required', 'date', 'before_or_equal:today'],
            'party' => ['nullable', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'currency' => ['required', Rule::in(array_keys(Format::currencyOptions()))],
            'fx_rate' => ['nullable', 'required_unless:currency,'.ExchangeRate::base(), 'numeric', 'gt:0', 'max:99999999.9999'],
            'department_id' => ['nullable', Rule::exists('departments', 'id')],
            'account_id' => ['nullable', Rule::exists('accounts', 'id')],
            'reason' => ['nullable', 'string', 'max:'.ActivityLogger::REASON_LIMIT],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'type' => __('capital.fields.type'),
            'moved_at' => __('capital.fields.date'),
            'party' => __('capital.fields.party'),
            'description' => __('capital.fields.description'),
            'amount' => __('income.fields.amount'),
            'currency' => __('income.fields.currency'),
            'fx_rate' => __('income.fields.fx_rate'),
        ];
    }

    private function blank(): void
    {
        $this->reset(['movementId', 'deleting', 'party', 'description', 'amount', 'fx_rate', 'department_id', 'reason']);
        $this->type = CapitalType::Deposit->value;
        $this->moved_at = today()->toDateString();
        $this->currency = ExchangeRate::base();
        $this->account_id = (string) Account::default()?->getKey();
        $this->resetValidation();
    }
}
