<?php

namespace App\Livewire\Treasury;

use App\Domain\Access\Enums\Ability;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Treasury\Actions\CreateAccount;
use App\Domain\Treasury\Actions\DeleteAccount;
use App\Domain\Treasury\Actions\SetAccountActive;
use App\Domain\Treasury\Actions\SetDefaultAccount;
use App\Domain\Treasury\Actions\UpdateAccount;
use App\Domain\Treasury\Enums\AccountType;
use App\Domain\Treasury\Exceptions\AccountException;
use App\Domain\Treasury\Models\Account;
use App\Support\Money;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

/**
 * The places the company's money sits, and what has gone out of each.
 *
 * It lives on the settings screen rather than in the sidebar, and that is
 * the matrix talking: §4 has no row for the accounts, so they belong with
 * the settings and the category tree — the manager's, and nobody else's.
 * A list of five rows is also not a destination; it is a card on a screen
 * somebody opens once a quarter.
 *
 * The figures beside each row are one side of the balance §10 asks for:
 * what left the safe, what left each bank. What goes *in* belongs to the
 * income module (P12.9), and the balance report that subtracts the two is
 * P12.13's — so this card says what it knows and does not pretend to a
 * balance it has no income to compute (D-077).
 *
 * Nothing here writes a row: the five actions in App\Domain\Treasury are
 * the way in, and they are where the refusals live — an account with
 * spending behind it is never deleted, and neither the default nor the
 * last active one is switched off.
 */
class Accounts extends Component
{
    public const DIALOG = 'account-form';

    /** The row being edited, or null while one is being added. */
    public ?int $accountId = null;

    public string $name_ar = '';

    public string $name_en = '';

    public ?string $type = null;

    public function mount(): void
    {
        $this->authorize(Ability::ManageSettings->value);
    }

    public function create(): void
    {
        $this->blank();
        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function edit(int $account): void
    {
        $model = Account::findOrFail($account);

        $this->blank();

        $this->accountId = $model->getKey();
        $this->name_ar = $model->name_ar;
        $this->name_en = $model->name_en;
        $this->type = $model->type->value;

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function save(CreateAccount $create, UpdateAccount $update): void
    {
        $this->authorize(Ability::ManageSettings->value);

        $data = $this->validate();

        $account = $this->accountId === null
            ? $create->handle($data)
            : $update->handle(Account::findOrFail($this->accountId), $data);

        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->toast(__($this->accountId === null
            ? 'accounts.messages.created'
            : 'accounts.messages.saved', ['name' => $account->name]));

        $this->blank();
    }

    public function toggle(int $account, SetAccountActive $action): void
    {
        $this->authorize(Ability::ManageSettings->value);

        $model = Account::findOrFail($account);

        try {
            $action->handle($model, ! $model->is_active);
        } catch (AccountException $exception) {
            $this->toast($exception->getMessage(), 'danger');

            return;
        }

        $this->toast(__($model->is_active
            ? 'accounts.messages.activated'
            : 'accounts.messages.deactivated', ['name' => $model->name]));
    }

    public function makeDefault(int $account, SetDefaultAccount $action): void
    {
        $this->authorize(Ability::ManageSettings->value);

        $model = $action->handle(Account::findOrFail($account));

        $this->toast(__('accounts.messages.default', ['name' => $model->name]));
    }

    public function remove(int $account, DeleteAccount $action): void
    {
        $this->authorize(Ability::ManageSettings->value);

        $model = Account::findOrFail($account);
        $name = $model->name;

        try {
            $action->handle($model);
        } catch (AccountException $exception) {
            $this->toast($exception->getMessage(), 'danger');

            return;
        }

        $this->toast(__('accounts.messages.deleted', ['name' => $name]));
    }

    public function render(): View
    {
        return view('livewire.treasury.accounts', [
            'accounts' => Account::query()->ordered()->get(),
            'usage' => $this->usage(),
            'types' => AccountType::options(),
            'heading' => __($this->accountId === null ? 'accounts.form.create' : 'accounts.form.edit'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name_ar' => ['required', 'string', 'max:100'],
            'name_en' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(AccountType::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name_ar' => __('accounts.fields.name_ar'),
            'name_en' => __('accounts.fields.name_en'),
            'type' => __('accounts.fields.type'),
        ];
    }

    /**
     * What has gone out of each account, and how many payments.
     *
     * One grouped query for the whole card rather than a count per row,
     * and the soft-deleted expenses are left out: a row in the bin is
     * money that did not leave, which is the same rule every other figure
     * in the system is read by.
     *
     * @return array<int, array{count: int, total: string}>
     */
    private function usage(): array
    {
        return Expense::query()
            ->selectRaw('account_id, COUNT(*) as payments, SUM(amount) as total')
            ->groupBy('account_id')
            ->get()
            ->mapWithKeys(fn (object $row) => [(int) $row->account_id => [
                'count' => (int) $row->payments,
                'total' => Money::of($row->total),
            ]])
            ->all();
    }

    private function toast(string $message, string $variant = 'success'): void
    {
        $this->dispatch('toast', message: $message, variant: $variant);
    }

    private function blank(): void
    {
        $this->accountId = null;
        $this->name_ar = '';
        $this->name_en = '';
        $this->type = AccountType::Bank->value;

        $this->resetValidation();
    }
}
