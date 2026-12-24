<?php

namespace App\Domain\Expenses\Enums;

/**
 * Which module wrote an expense nobody typed.
 *
 * Null is the ordinary case — somebody recorded a payment on the
 * expenses screen. These three are the rows the system raises by itself,
 * each one the other side of a decision taken somewhere else:
 *
 *  - BadDebt: a receivable written off (§7). The expense is dated the
 *    day of the decision and points back at the client it was owed by.
 *  - Payroll: a month's salaries posted from the payroll run (P14.1).
 *  - Recurring: a repeating expense raised on its due date (P14.6).
 *
 * A row carrying one of these is not a row to edit by hand: the figure
 * belongs to the decision that produced it, and the way to change it is
 * to change that decision.
 */
enum SystemSource: string
{
    case BadDebt = 'bad_debt';
    case Payroll = 'payroll';
    case Recurring = 'recurring';

    public function label(): string
    {
        return __('enums.system_source.'.$this->value);
    }
}
