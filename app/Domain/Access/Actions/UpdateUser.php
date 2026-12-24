<?php

namespace App\Domain\Access\Actions;

use App\Domain\Access\Enums\Role;
use App\Domain\Access\Exceptions\AccessException;
use App\Domain\Access\Services\UserDirectory;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

/**
 * Edits an account: the name, the address, and what the person may do.
 *
 * Two changes are refused however many permissions the person making
 * them has. Nobody may change their own role — a manager who demotes
 * themselves is locked out of the screen that would put it back — and the
 * last active manager may not be demoted by anybody, for the same reason
 * one level up. Both refusals carry a sentence written for the reader
 * (AccessException), because both are reached by a plausible mistake.
 *
 * The password is not here. It is handed over rather than typed into an
 * edit form, which is what ResetUserPassword is for.
 */
class UpdateUser
{
    public const FIELDS = ['name', 'email', 'role'];

    public function __construct(
        private readonly UserDirectory $directory,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws AccessException
     */
    public function handle(User $user, array $attributes): User
    {
        $attributes = Arr::only($attributes, self::FIELDS);

        $role = array_key_exists('role', $attributes)
            ? ($attributes['role'] instanceof Role ? $attributes['role'] : Role::from((string) $attributes['role']))
            : $user->role;

        if ($role !== $user->role) {
            $this->guardRoleChange($user);
        }

        $user->fill(Arr::except($attributes, ['role']));
        $user->role = $role;

        $changes = $this->log->pendingChanges($user);

        $user->save();

        if ($changes !== []) {
            $this->log->record('updated', $user, $changes);
        }

        return $user;
    }

    /**
     * @throws AccessException
     */
    private function guardRoleChange(User $user): void
    {
        /*
         * The last manager first, and that order is the whole usefulness
         * of these two messages. Only a manager reaches this screen, so
         * the only way to demote the last active manager is to be them —
         * and "you cannot change your own role" would be true and no
         * help, while "make somebody else a manager first" says what to
         * do. With a second manager in place the same click gets the
         * other message, which is also the true one: another manager has
         * to do it.
         */
        if ($this->directory->isLastActiveManager($user)) {
            throw AccessException::lastManager();
        }

        if ($user->getKey() === Auth::id()) {
            throw AccessException::ownRole();
        }
    }
}
