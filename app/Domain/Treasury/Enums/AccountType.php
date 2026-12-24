<?php

namespace App\Domain\Treasury\Enums;

/**
 * What kind of place an account is.
 *
 * The four the specification names (§3-5): the safe, a bank account, an
 * electronic wallet, InstaPay. The kinds are closed and the rows are not —
 * a company with three banks has three accounts of one kind, which is the
 * whole reason the accounts are a table and the kinds are an enum.
 *
 * It exists so that a reader can tell the rows apart at a glance and so
 * that the balance report (§10) can say "the safe, and every bank, and
 * every wallet" without reading names.
 */
enum AccountType: string
{
    case Cash = 'cash';

    case Bank = 'bank';

    case Wallet = 'wallet';

    case Instapay = 'instapay';

    public function label(): string
    {
        return __('enums.account_type.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label()])
            ->all();
    }
}
