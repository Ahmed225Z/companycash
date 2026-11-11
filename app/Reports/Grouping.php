<?php

namespace App\Reports;

/**
 * What the rows of a report are.
 *
 * A report is one period read along one dimension, and this is the list
 * of dimensions the system can read it along. Each one is a reading that
 * already exists somewhere on the dashboard — the ring of categories, the
 * trend by month, the payment methods, the beneficiaries — so a report is
 * never a new figure, only an existing one laid out as rows (D-067).
 *
 * Whether a dimension can say how many expenses are behind each row is
 * part of the dimension, not of the sheet: the two time dimensions are
 * read from a chart's series, which carries an amount per point and no
 * count, and a count query per month invented here would be a second
 * source for a figure the dashboard reads one way.
 */
enum Grouping: string
{
    case Category = 'category';
    case Month = 'month';
    case Year = 'year';
    case PaymentMethod = 'payment_method';
    case Beneficiary = 'beneficiary';

    public function label(): string
    {
        return __('reports.filters.group_by_'.$this->value);
    }

    /**
     * Whether each row can carry the number of expenses behind it.
     */
    public function counts(): bool
    {
        return match ($this) {
            self::Month, self::Year => false,
            default => true,
        };
    }

    /**
     * The one a chosen value names, or the default.
     *
     * The value reaches this from a query string, so it is read against
     * the closed list rather than trusted (D-021).
     */
    public static function read(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Category;
    }

    /**
     * @return list<self>
     */
    public static function offered(): array
    {
        return self::cases();
    }
}
