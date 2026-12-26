<?php

namespace App\Livewire\Account;

use App\Domain\Access\Actions\ChangePassword;
use App\Domain\Access\Passwords;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Your own password, changed by you (§13).
 *
 * The current one is asked for first: an open screen on somebody's desk
 * must not be enough to take their account. Wrong guesses are counted,
 * as they are on the sign-in form.
 */
class Password extends Component
{
    private const MAX_ATTEMPTS = 5;

    public string $current = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function save(ChangePassword $action): void
    {
        /** @var User $user */
        $user = auth()->user();

        $this->validate();

        $key = 'change-password|'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'current' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]),
            ]);
        }

        if (! Hash::check($this->current, $user->password)) {
            RateLimiter::hit($key);

            throw ValidationException::withMessages(['current' => __('account.password.wrong')]);
        }

        RateLimiter::clear($key);

        $action->handle($user, $this->password, session()->getId());

        $this->reset('current', 'password', 'password_confirmation');

        $this->dispatch('toast', message: __('account.password.changed'), variant: 'success');
    }

    public function render(): View
    {
        return view('livewire.account.password');
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'current' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current', ...Passwords::rules()],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'current' => __('account.password.current'),
            'password' => __('account.password.new'),
        ];
    }
}
