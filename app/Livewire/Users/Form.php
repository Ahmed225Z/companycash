<?php

namespace App\Livewire\Users;

use App\Domain\Access\Actions\CreateUser;
use App\Domain\Access\Actions\UpdateUser;
use App\Domain\Access\Enums\Ability;
use App\Domain\Access\Enums\Role;
use App\Domain\Access\Exceptions\AccessException;
use App\Domain\Access\Passwords;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The drawer that creates an account or edits one.
 *
 * The password is asked for once, when the account is made, and never
 * again: an edit form with a password field on it is a form somebody
 * changes a colleague's password from by accident. Afterwards there is
 * one way to give somebody a new one, and it is the reset on the row
 * beside this drawer, which generates it and shows it once.
 *
 * The role is a plain <select> over the three the specification names.
 * What each one means is not explained here — it is drawn out in full on
 * the screen behind this drawer, read from the matrix itself, so the
 * answer to "what will this person be able to do?" is a list and not a
 * word.
 */
class Form extends Component
{
    public const DIALOG = 'user-form';

    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    public ?string $role = null;

    public string $password = '';

    public function mount(): void
    {
        $this->authorize(Ability::ManageUsers->value);
    }

    #[On('user-create')]
    public function create(): void
    {
        $this->blank();

        $this->show();
    }

    #[On('user-edit')]
    public function edit(int $user): void
    {
        $model = User::findOrFail($user);

        $this->blank();

        $this->userId = $model->getKey();
        $this->name = $model->name;
        $this->email = $model->email;
        $this->role = $model->role?->value;

        $this->show();
    }

    public function save(CreateUser $create, UpdateUser $update): void
    {
        $this->authorize(Ability::ManageUsers->value);

        $data = $this->validate();

        try {
            $user = $this->userId === null
                ? $create->handle($data)
                : $update->handle(User::findOrFail($this->userId), $data);
        } catch (AccessException $exception) {
            // The two refusals that are about who is asking rather than
            // about what was typed: shown against the role, which is the
            // field both of them are about.
            $this->addError('role', $exception->getMessage());

            return;
        }

        $this->dispatch('users-changed');
        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->dispatch('toast', message: __($this->userId === null
            ? 'users.messages.created'
            : 'users.messages.saved', ['name' => $user->name]), variant: 'success');

        $this->blank();
    }

    public function render(): View
    {
        return view('livewire.users.form', [
            'roles' => Role::options(),
            'editing' => $this->userId !== null,
            'heading' => __($this->userId === null ? 'users.form.create' : 'users.form.edit'),
            'minimum' => Passwords::MINIMUM,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($this->userId),
            ],
            'role' => ['required', Rule::enum(Role::class)],
            // Asked for on the way in and nowhere else: an account being
            // edited keeps the password it has.
            'password' => $this->userId === null
                ? ['required', ...Passwords::rules()]
                : ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => __('users.fields.name'),
            'email' => __('users.fields.email'),
            'role' => __('users.fields.role'),
            'password' => __('users.fields.password'),
        ];
    }

    private function blank(): void
    {
        $this->userId = null;
        $this->name = '';
        $this->email = '';
        $this->role = Role::OfficeManager->value;
        $this->password = '';

        $this->resetValidation();
    }

    private function show(): void
    {
        $this->dispatch('dialog-open', name: self::DIALOG);
    }
}
