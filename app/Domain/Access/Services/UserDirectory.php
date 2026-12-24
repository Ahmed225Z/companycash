<?php

namespace App\Domain\Access\Services;

use App\Domain\Access\Enums\Role;
use App\Models\User;

/**
 * The questions about the set of accounts rather than about one of them.
 *
 * There is exactly one that matters: whether the system still has
 * somebody who can hand permissions out. The manager's role is the only
 * one that holds ManageUsers, so an installation whose last active
 * manager is switched off or demoted is an installation nobody can get
 * back into — and that is a mistake a screen has to refuse, not warn
 * about.
 */
class UserDirectory
{
    /**
     * Active managers, optionally ignoring one account.
     *
     * The account being changed is excluded rather than subtracted
     * afterwards, so the count answers "who would be left".
     */
    public function activeManagers(?User $except = null): int
    {
        return User::query()
            ->where('role', Role::Manager->value)
            ->where('is_active', true)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->count();
    }

    /**
     * Whether this account is the only way back in.
     */
    public function isLastActiveManager(User $user): bool
    {
        return $user->role === Role::Manager
            && $user->is_active
            && $this->activeManagers(except: $user) === 0;
    }
}
