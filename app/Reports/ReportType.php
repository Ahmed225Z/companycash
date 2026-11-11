<?php

namespace App\Reports;

use App\Domain\Expenses\DTOs\DateRange;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\GroupedSheet;
use App\Exports\Sheets\LimitsSheet;
use App\Exports\Sheets\ReportSheet;
use App\Exports\Sheets\SubscriptionsSheet;

/**
 * The seven reports the specification names, and what each one is made
 * of.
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
            self::Subscriptions, self::Limits => false,
            default => true,
        };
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
            default => null,
        };
    }

    /**
     * Whether this report is also the printed document.
     *
     * The document in P8.2 is built around the period's categories sheet,
     * down to its totals row (D-054). Offering it under the other six
     * would be handing somebody a PDF that reports something other than
     * the table they were looking at.
     */
    public function printable(): bool
    {
        return $this === self::Categories;
    }

    /**
     * The sheet this report produces, with the screen's filters in force.
     */
    public function builder(DateRange $range, Grouping $chosen): SheetBuilder
    {
        return match ($this) {
            self::Expenses => new GroupedSheet($range, $chosen),
            self::Monthly => new GroupedSheet($range, Grouping::Month),
            self::Yearly => new GroupedSheet($range, Grouping::Year),
            self::Beneficiaries => new GroupedSheet($range, Grouping::Beneficiary),
            self::Categories => new ReportSheet($range),
            self::Subscriptions => new SubscriptionsSheet,
            self::Limits => new LimitsSheet,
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
        return self::tryFrom((string) $value) ?? self::Expenses;
    }
}
