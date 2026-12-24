<?php

namespace App\Domain\Treasury\Actions;

use App\Domain\Treasury\Models\Account;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Moves the fallback to another account.
 *
 * One row carries the flag, so this is two writes and they are one
 * change: a system with two defaults and a system with none are the same
 * bug — an expense that names no account would have no answer or two.
 * Hence the transaction, and hence this being an action of its own rather
 * than a field on the form.
 *
 * Switching an account on is part of the move: the fallback is where the
 * next expense goes, and it cannot be somewhere the system has been told
 * is closed.
 */
class SetDefaultAccount
{
    public function __construct(private readonly ActivityLogger $log) {}

    public function handle(Account $account): Account
    {
        if ($account->is_default && $account->is_active) {
            return $account;
        }

        $previous = Account::default();

        DB::transaction(function () use ($account) {
            Account::query()->where('is_default', true)->update(['is_default' => false]);

            $account->is_default = true;
            $account->is_active = true;
            $account->save();
        });

        $this->log->record('updated', $account, [
            'is_default' => ['from' => false, 'to' => true],
        ]);

        // The row that lost it leaves its own line: the trail is read by
        // somebody asking what changed, and "this one stopped being the
        // default" is half of what happened.
        if ($previous !== null && $previous->isNot($account)) {
            $this->log->record('updated', $previous, [
                'is_default' => ['from' => true, 'to' => false],
            ]);
        }

        return $account;
    }
}
