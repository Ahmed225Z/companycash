<?php

namespace App\Domain\Expenses\Enums;

use App\Domain\Expenses\DTOs\DateRange;

/**
 * The periods the dashboard offers, and what each one means.
 *
 * The week runs Saturday to Friday and the year follows the configured
 * fiscal year, so every figure on the dashboard agrees with the limits.
 */
enum DatePreset: string
{
    case Today = 'today';
    case Yesterday = 'yesterday';
    case ThisWeek = 'this_week';
    case LastWeek = 'last_week';
    case ThisMonth = 'this_month';
    case LastMonth = 'last_month';
    case Last30Days = 'last_30_days';
    case Last6Months = 'last_6_months';
    case Last12Months = 'last_12_months';
    case ThisYear = 'this_year';
    case LastYear = 'last_year';
    case AllTime = 'all_time';
    case Custom = 'custom';

    public function label(): string
    {
        return __('analytics.presets.'.$this->value);
    }

    /**
     * The period this preset refers to on the given day.
     */
    public function range(mixed $on = null): DateRange
    {
        return DateRange::preset($this, $on);
    }

    /**
     * The period a comparison should be made against.
     *
     * "This month" is compared with last month rather than with the
     * previous thirty days, which is what anyone reading a month-on-month
     * figure expects.
     */
    public function comparison(): ?self
    {
        return match ($this) {
            self::Today => self::Yesterday,
            self::ThisWeek => self::LastWeek,
            self::ThisMonth => self::LastMonth,
            self::ThisYear => self::LastYear,
            self::AllTime, self::Custom => null,
            default => $this,
        };
    }

    /**
     * Presets offered in the dashboard's period filter, in order.
     *
     * @return list<self>
     */
    public static function filters(): array
    {
        return [
            self::Today,
            self::Yesterday,
            self::ThisWeek,
            self::ThisMonth,
            self::LastMonth,
            self::Last6Months,
            self::ThisYear,
            self::Custom,
        ];
    }
}
