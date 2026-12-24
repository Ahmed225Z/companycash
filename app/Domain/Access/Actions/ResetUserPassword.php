<?php

namespace App\Domain\Access\Actions;

use App\Domain\Access\Passwords;
use App\Models\User;
use App\Support\ActivityLogger;

/**
 * Hands somebody a new password.
 *
 * §13's "forgot my password — through the manager": there is no email on
 * this system, so the way back in is a manager generating a password and
 * giving it to the person. The new password is returned so the screen can
 * show it once, and it is the only thing in the system that is shown and
 * not stored in readable form — the column holds the hash, and the trail
 * records that a reset happened and never what it was.
 *
 * Every other session of that account is left alone on purpose: a reset
 * is usually somebody who cannot get in, not somebody being thrown out.
 * Switching an account off is how a person is stopped (SetUserActive).
 */
class ResetUserPassword
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @return string The new password, to be read once and not stored.
     */
    public function handle(User $user): string
    {
        $password = Passwords::generate();

        $user->password = $password;
        $user->setRememberToken(null);
        $user->save();

        $this->log->record('updated', $user, [
            // The fact, not the value: a trail that carries passwords is
            // a trail that leaks them.
            'password' => ['from' => null, 'to' => null],
        ]);

        return $password;
    }
}
