<?php

namespace App\Domain\Clients\Enums;

/**
 * Whether the company is still working with this client.
 *
 * Two states and not a longer ladder. §10 asks for "new and stopped
 * clients", so the only distinction the reports need is whether the
 * relationship is live; a pipeline of leads and prospects is a different
 * system, and inventing stages here would mean every later report has to
 * decide which of them counts as income.
 *
 * A stopped client is never deleted: the income already collected from
 * them is the company's history, and §10's client report reads years
 * back. Stopping one takes them out of the choices on the income form
 * and leaves every figure behind them standing.
 */
enum ClientStatus: string
{
    case Active = 'active';

    case Stopped = 'stopped';

    public function label(): string
    {
        return __('enums.client_status.'.$this->value);
    }

    /**
     * The states as a <select> reads them: value => label.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label()])
            ->all();
    }
}
