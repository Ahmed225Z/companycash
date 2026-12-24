<?php

namespace App\Domain\Treasury\Actions;

use App\Domain\Treasury\Exceptions\AccountException;
use App\Domain\Treasury\Models\Account;
use App\Support\ActivityLogger;

/**
 * Switches an account off, or back on.
 *
 * What happens to a bank account that was closed: it stops being offered
 * and keeps every expense already filed against it. Deleting it would
 * take the history with it, which is why this exists and why the delete
 * refuses as soon as there is any.
 *
 * Two refusals, and both are about the next expense rather than about
 * this row: the default account stays on, because it is where a movement
 * that names nothing goes, and the last one standing stays on, because
 * something has to be.
 */
class SetAccountActive
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws AccountException
     */
    public function handle(Account $account, bool $active): Account
    {
        if (! $active) {
            if ($account->is_default) {
                throw AccountException::isDefault($account);
            }

            $others = Account::query()->active()->whereKeyNot($account->getKey())->count();

            if ($others === 0) {
                throw AccountException::lastActive();
            }
        }

        if ($account->is_active === $active) {
            return $account;
        }

        $account->is_active = $active;

        $changes = $this->log->pendingChanges($account);

        $account->save();

        $this->log->record('updated', $account, $changes);

        return $account;
    }
}
