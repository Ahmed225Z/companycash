<?php

namespace App\Domain\Treasury\Exceptions;

use App\Domain\Treasury\Models\Account;
use RuntimeException;

/**
 * A refusal the person on the screen is meant to read.
 *
 * Three of them, and all three protect the same promise: every movement
 * in the system names an account, and the account it names is still
 * there. An account with spending behind it cannot be deleted, the
 * default cannot be deleted or switched off, and the last one standing
 * cannot go either — because the next expense would have nowhere to come
 * out of.
 *
 * The message is written for the reader, like AccessException's (D-023).
 */
class AccountException extends RuntimeException
{
    public static function inUse(Account $account, int $expenses): self
    {
        return new self(__('accounts.errors.in_use', [
            'name' => $account->name,
            'count' => $expenses,
        ]));
    }

    public static function isDefault(Account $account): self
    {
        return new self(__('accounts.errors.is_default', ['name' => $account->name]));
    }

    public static function lastActive(): self
    {
        return new self(__('accounts.errors.last_active'));
    }
}
