<?php

namespace App\Domain\Treasury\Actions;

use App\Domain\Treasury\Models\Account;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;

/**
 * Edits an account's own fields.
 *
 * The name and the kind, and nothing else: switching one off is
 * SetAccountActive and moving the fallback is SetDefaultAccount, because
 * both of those are refusals waiting to happen and neither belongs in a
 * form's save.
 */
class UpdateAccount
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Account $account, array $attributes): Account
    {
        $account->fill(Arr::only($attributes, ['name_ar', 'name_en', 'type', 'sort_order']));

        $changes = $this->log->pendingChanges($account);

        $account->save();

        if ($changes !== []) {
            $this->log->record('updated', $account, $changes);
        }

        return $account;
    }
}
