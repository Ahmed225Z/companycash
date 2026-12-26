<?php

namespace App\Exports;

/**
 * The things this system can hand over as a file.
 *
 * Each one is a screen somebody is already looking at: the expenses
 * table, the categories tree, the period's figures, the categories that
 * are over, near or short of a limit, and what gets paid again next
 * month. An export is not a separate report with its own rules — it is
 * the screen in force, in a file, which is why every one of them is
 * reached from the screen itself and carries that screen's filters.
 *
 * The reports screen does not break that rule, it is the clearest case
 * of it: there the sheet is what is on screen, drawn from the very object
 * the file is written from, so the table and the download cannot differ
 * by so much as a rounding (D-067).
 */
enum Dataset: string
{
    case Expenses = 'expenses';
    case Categories = 'categories';
    case Report = 'report';
    case Limits = 'limits';
    case Subscriptions = 'subscriptions';
    case ClientCosts = 'client_costs';
    case Ledger = 'ledger';
    case Balances = 'balances';
    case Taxes = 'taxes';
    case Departments = 'departments';
    case Clients = 'clients';
    case Sources = 'sources';
    case Sales = 'sales';
    case Commissions = 'commissions';
    case Advances = 'advances';
    case Turnover = 'turnover';
    case Trend = 'trend';
    case ServiceYears = 'service_years';
    case Aging = 'aging';
    case BadDebts = 'bad_debts';
    case NetPosition = 'net_position';
    case Assets = 'assets';

    public function label(): string
    {
        return __('exports.datasets.'.$this->value);
    }

    /**
     * The start of every file name this dataset produces.
     *
     * Kept to ASCII on purpose: a file name is read by Windows, by a mail
     * attachment and by whoever is looking for it in a downloads folder
     * six weeks later, and the period in it tells them more than Arabic
     * in a name some of those readers will mangle. The period follows,
     * and the heading row inside the file is in the reader's language.
     */
    public function stem(string $suffix = ''): string
    {
        return $suffix === '' ? $this->value : $this->value.'-'.$suffix;
    }

    /**
     * The dataset a stored file came from, read back off its name.
     */
    public static function ofFile(string $fileName): ?self
    {
        return self::tryFrom(explode('-', pathinfo($fileName, PATHINFO_FILENAME))[0] ?? '');
    }
}
