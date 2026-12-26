<?php

namespace App\Domain\Treasury\Actions;

use App\Domain\Treasury\Exceptions\AccountException;
use App\Domain\Treasury\Models\Account;
use App\Support\ActivityLogger;
use App\Support\References;

/**
 * Removes an account that nothing was ever paid out of.
 *
 * A hard delete and no trash, which is the one case where that is the
 * kinder answer: an account with spending behind it is refused outright,
 * so what this deletes is a row somebody typed by mistake, and a mistake
 * does not need a second screen to be recovered from.
 *
 * The refusal is here rather than left to the foreign key. The database
 * would also stop it — the column restricts on delete — but it would stop
 * it with an SQL error, and "the bank account has 474 expenses filed
 * against it, switch it off instead" is the sentence the manager needs.
 */
class DeleteAccount
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws AccountException
     */
    public function handle(Account $account): void
    {
        if ($account->is_default) {
            throw AccountException::isDefault($account);
        }

        $expenses = References::count('account_id', $account->getKey(), [
            'expenses', 'income_entries', 'income_direct_costs', 'capital_movements', 'payroll_sheets', 'recurring_templates',
        ]);

        if ($expenses > 0) {
            throw AccountException::inUse($account, $expenses);
        }

        // Read before the row goes, so the trail keeps what it said.
        $departing = $this->log->departing($account);

        $account->delete();

        $this->log->record('deleted', $account, $departing);
    }
}
