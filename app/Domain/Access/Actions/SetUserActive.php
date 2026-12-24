<?php

namespace App\Domain\Access\Actions;

use App\Domain\Access\Exceptions\AccessException;
use App\Domain\Access\Services\UserDirectory;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\Auth;

/**
 * Switches an account on or off.
 *
 * This is what happens to somebody who leaves, and it is deliberately not
 * a delete: every movement they recorded names them through created_by,
 * and that column is null-on-delete, so removing the row would quietly
 * erase the authorship of their work. An account that is off cannot sign
 * in (LoginRequest) and can do nothing even if a session is still open
 * (User::allows).
 *
 * Nobody may switch themselves off, and the last active manager may not
 * be switched off at all — the two ways to leave the system with no way
 * back in.
 */
class SetUserActive
{
    public function __construct(
        private readonly UserDirectory $directory,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @throws AccessException
     */
    public function handle(User $user, bool $active): User
    {
        if (! $active) {
            $this->guardDeactivation($user);
        }

        if ($user->is_active === $active) {
            return $user;
        }

        $user->is_active = $active;

        $changes = $this->log->pendingChanges($user);

        $user->save();

        $this->log->record('updated', $user, $changes);

        return $user;
    }

    /**
     * @throws AccessException
     */
    private function guardDeactivation(User $user): void
    {
        // The last manager first, for the reason UpdateUser gives: the
        // only person who can switch off the last active manager is that
        // manager, and the message that helps them is the one that says
        // to make somebody else a manager first.
        if ($this->directory->isLastActiveManager($user)) {
            throw AccessException::lastManager();
        }

        if ($user->getKey() === Auth::id()) {
            throw AccessException::ownState();
        }
    }
}
