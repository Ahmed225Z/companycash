<?php

namespace App\Livewire\Users;

use App\Domain\Access\Actions\ResetUserPassword;
use App\Domain\Access\Actions\SetUserActive;
use App\Domain\Access\Enums\Ability;
use App\Domain\Access\Exceptions\AccessException;
use App\Models\User;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Who has an account, and what each one may do.
 *
 * Three things happen from a row: it is edited (the drawer beside it),
 * its password is reset, and it is switched off or back on. None of them
 * is written here — the actions in App\Domain\Access\Actions are the only
 * way into the table, and they are where the two refusals live: nobody
 * takes their own access away, and the last active manager stays.
 *
 * A reset is the one thing in this system that is shown and never stored
 * in a form anybody can read again. The new password comes back from the
 * action, is held for exactly as long as the dialog is open, and is then
 * dropped — reload the screen and it is gone, because the only copy left
 * is the hash in the column and whatever the manager wrote down.
 */
class Table extends Component
{
    public const DIALOG = 'user-password';

    /** The account a password was just issued for, while the dialog is open. */
    public ?int $issuedFor = null;

    /** The password itself. Never stored, never logged — read once. */
    public ?string $issued = null;

    public function mount(): void
    {
        $this->authorize(Ability::ManageUsers->value);
    }

    #[On('users-changed')]
    public function refresh(): void
    {
        // The drawer saved; the list below is re-rendered by the round
        // trip this event already costs.
    }

    public function create(): void
    {
        $this->dispatch('user-create');
    }

    public function edit(int $user): void
    {
        $this->dispatch('user-edit', user: $user);
    }

    public function resetPassword(int $user, ResetUserPassword $action): void
    {
        $this->authorize(Ability::ManageUsers->value);

        $model = User::findOrFail($user);

        $this->issued = $action->handle($model);
        $this->issuedFor = $model->getKey();

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    /**
     * Close the dialog and forget the password with it.
     */
    public function forget(): void
    {
        $this->issued = null;
        $this->issuedFor = null;

        $this->dispatch('dialog-close', name: self::DIALOG);
    }

    public function toggle(int $user, SetUserActive $action): void
    {
        $this->authorize(Ability::ManageUsers->value);

        $model = User::findOrFail($user);

        try {
            $action->handle($model, ! $model->is_active);
        } catch (AccessException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), variant: 'danger');

            return;
        }

        $this->dispatch('toast', message: __($model->is_active
            ? 'users.messages.activated'
            : 'users.messages.deactivated', ['name' => $model->name]), variant: 'success');
    }

    public function render(): View
    {
        return view('livewire.users.table', [
            // Few enough to read on one screen, and an account nobody
            // can find is an account nobody switches off: no paging here.
            'users' => User::query()->orderBy('name')->get(),
            'issuedTo' => $this->issuedFor === null ? null : User::find($this->issuedFor),
            // Which row is the person reading it: their own account is
            // the one whose role and state they may not change.
            'self' => auth()->id(),
        ]);
    }
}
