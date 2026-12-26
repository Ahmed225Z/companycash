<?php

namespace App\Reports;

use App\Domain\Access\Enums\Ability;
use App\Domain\Expenses\DTOs\DateRange;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\BalancesSheet;
use App\Exports\Sheets\ClientCostsSheet;
use App\Exports\Sheets\DecisionSheet;
use App\Exports\Sheets\GroupedSheet;
use App\Exports\Sheets\LedgerSheet;
use App\Exports\Sheets\LimitsSheet;
use App\Exports\Sheets\ReportSheet;
use App\Exports\Sheets\SubscriptionsSheet;
use App\Exports\Sheets\TaxesSheet;

/**
 * The reports on offer, and what each one is made of.
 *
 * Four of them are the grouped period with its grouping already chosen —
 * the monthly, the yearly and the beneficiaries reports are the expenses
 * report with one of its five dimensions fixed, which is what "ready-made
 * report" means and why there is one GroupedSheet behind all four rather
 * than four classes saying the same thing differently.
 *
 * The other three have a shape a grouping cannot express: the categories
 * report carries the tree, with the branch above each row and the level
 * it sits at; the subscriptions report is a rate rather than a period;
 * and the limits report is a reading of today against the maximums, with
 * no period in it at all. Those three are the sheets the categories
 * screen, the dashboard and the limits screen already produce, so the
 * reports screen offers them rather than writing them a second time
 * (D-067).
 *
 * The next four came with the income (§10): what was spent on clients,
 * the profit and loss ledger, what is in each account, and the tax owed.
 * The rest are the ones a decision is made from, and share one sheet
 * (DecisionSheet).
 *
 * Which filters a report is read with is part of the report, not of the
 * screen: a period field over a reading that has no period would be a
 * control that does nothing, and two of these have none.
 */
enum ReportType: string
{
    case Expenses = 'expenses';
    case Categories = 'categories';
    case Monthly = 'monthly';
    case Yearly = 'yearly';
    case Beneficiaries = 'beneficiaries';
    case Subscriptions = 'subscriptions';
    case Limits = 'limits';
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
        return __('reports.types.'.$this->value);
    }

    /**
     * Whether the chosen period is in force on this report.
     */
    public function usesPeriod(): bool
    {
        return match ($this) {
            self::Subscriptions, self::Limits, self::Trend, self::ServiceYears, self::Aging, self::Advances => false,
            default => true,
        };
    }

    /**
     * Whether it is read by service and by salesperson (§10, clients).
     */
    public function filtersIncome(): bool
    {
        return $this === self::Clients;
    }

    /**
     * The owners' money is the general manager's to read (§4), here as
     * on its own screen.
     */
    private function restricted(): bool
    {
        return in_array($this, [self::NetPosition, self::Assets], true);
    }

    /**
     * The ones this person may open.
     *
     * @return list<self>
     */
    public static function offered(): array
    {
        $all = (bool) auth()->user()?->allows(Ability::ManageSettings);

        return array_values(array_filter(self::cases(), fn (self $report) => $all || ! $report->restricted()));
    }

    /**
     * Whether the reader picks what the rows are.
     *
     * One report asks and the rest have answered already.
     */
    public function chooses(): bool
    {
        return $this === self::Expenses;
    }

    /**
     * What this report says about itself beyond its name, where there is
     * something a reader has to know to read it.
     */
    public function note(): ?string
    {
        return match ($this) {
            self::Subscriptions => __('dashboard.subscriptions.subtitle', [
                'count' => SubscriptionsSheet::MONTHS,
            ]),
            self::Limits => __('limits.subtitle'),
            self::ClientCosts => __('reports.client_costs.note'),
            self::Ledger => __('reports.ledger.note'),
            self::Balances => __('reports.balances.note'),
            self::Taxes => __('reports.taxes.note'),
            self::Expenses, self::Categories, self::Monthly, self::Yearly, self::Beneficiaries => null,
            default => __('reports.notes.'.$this->value),
        };
    }

    /**
     * Whether what was spent on clients is shown under this one: the
     * reports of the company's own spending, and only those (§3-4).
     */
    public function carriesClientCosts(): bool
    {
        return in_array($this, [self::Expenses, self::Categories, self::Monthly, self::Yearly], true);
    }

    /**
     * The sheet this report produces, with the screen's filters in force.
     */
    public function builder(DateRange $range, Grouping $chosen, ?int $service = null, ?int $seller = null): SheetBuilder
    {
        return match ($this) {
            self::Expenses => new GroupedSheet($range, $chosen),
            self::Monthly => new GroupedSheet($range, Grouping::Month),
            self::Yearly => new GroupedSheet($range, Grouping::Year),
            self::Beneficiaries => new GroupedSheet($range, Grouping::Beneficiary),
            self::Categories => new ReportSheet($range),
            self::Subscriptions => new SubscriptionsSheet,
            self::Limits => new LimitsSheet,
            self::ClientCosts => new ClientCostsSheet($range),
            self::Ledger => new LedgerSheet($range),
            self::Balances => new BalancesSheet($range->end),
            self::Taxes => new TaxesSheet($range),
            default => new DecisionSheet($this, $range, $service, $seller),
        };
    }

    /**
     * The one a chosen value names, or the first of them.
     *
     * The value reaches this from a query string, so it is read against
     * the closed list rather than trusted (D-021).
     */
    public static function read(?string $value): self
    {
        $report = self::tryFrom((string) $value);

        return $report !== null && in_array($report, self::offered(), true) ? $report : self::Expenses;
    }
}
