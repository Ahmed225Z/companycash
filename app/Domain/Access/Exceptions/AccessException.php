<?php

namespace App\Domain\Access\Exceptions;

use RuntimeException;

/**
 * A refusal the person on the screen is meant to read.
 *
 * Not the same thing as an authorisation failure: those are the Gate's,
 * and they end as a 403. These are the two ways a manager with every
 * permission can still lock the system — by taking their own access away,
 * or by switching off the last account that could give it back — and the
 * message is written for the reader, like TreeException's (D-023).
 */
class AccessException extends RuntimeException
{
    public static function ownRole(): self
    {
        return new self(__('users.errors.own_role'));
    }

    public static function ownState(): self
    {
        return new self(__('users.errors.own_state'));
    }

    public static function lastManager(): self
    {
        return new self(__('users.errors.last_manager'));
    }
}
