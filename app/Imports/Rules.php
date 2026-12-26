<?php

namespace App\Imports;

use App\Domain\Periods\Models\PeriodLock;
use App\Domain\Treasury\Models\ExchangeRate;
use App\Support\Format;
use App\Support\Money;

/**
 * The general rules of Annex C, read the same way for every template.
 */
final class Rules
{
    /**
     * Any row with «إجمالي», «مجموع» or "Total" written in it (§11).
     *
     * A sheet's own total row is the one line that would double a whole
     * year without looking wrong, so the word is enough.
     *
     * @param  iterable<mixed>  $cells
     */
    public static function isTotal(iterable $cells): bool
    {
        foreach ($cells as $cell) {
            if (preg_match('/(?<!\p{L})(ال|لل|و)?([إأا]جمال[يى]|مجموع|total|subtotal)(?!\p{L})/ui', (string) $cell) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  bool  $guarded  false where the date is only being read, for the
     *                         reconciliation, and nothing is written on it
     *
     * @throws RowProblem
     */
    public static function date(string $cell, bool $guarded = true): string
    {
        $date = Value::date($cell);

        if ($date === null) {
            throw RowProblem::because(__('imports.errors.bad_date', ['value' => $cell]));
        }

        if ($guarded) {
            self::open($date, $cell);
        }

        return $date;
    }

    /**
     * A month written `2025-05`, or the first of it where the spreadsheet
     * turned that into a date by itself.
     */
    public static function month(string $cell, bool $guarded = true): string
    {
        $text = Value::latin($cell);

        $month = preg_match('/^(20\d\d)[-\/](0?[1-9]|1[0-2])$/', $text, $parts) === 1
            ? sprintf('%d-%02d', $parts[1], $parts[2])
            : substr((string) Value::date($cell), 0, 7);

        if ($month === '') {
            throw RowProblem::because(__('imports.errors.bad_month', ['value' => $cell]));
        }

        if ($guarded) {
            self::open($month.'-01', $cell);
        }

        return $month;
    }

    /**
     * An amount above zero.
     */
    public static function amount(string $cell): string
    {
        $amount = self::figure($cell);

        if (! Money::isPositive($amount)) {
            throw RowProblem::because(__('imports.errors.not_positive', ['value' => $cell]));
        }

        return $amount;
    }

    /**
     * A figure that may be nothing at all: a bonus nobody was given.
     */
    public static function figure(string $cell): string
    {
        if ($cell === '') {
            return '0.00';
        }

        $amount = Value::amount($cell);

        if ($amount === null) {
            throw RowProblem::because(__('imports.errors.bad_amount', ['value' => $cell]));
        }

        if (Money::greaterThan(0, $amount)) {
            throw RowProblem::because(__('imports.errors.negative', ['value' => $cell]));
        }

        return $amount;
    }

    /**
     * Empty means pounds. Any other currency brings its rate with it:
     * the system has no way to know what a dollar was in 2016.
     *
     * @return array{currency: string, fx_rate: ?string}
     */
    public static function currency(string $currency, string $rate): array
    {
        $code = $currency === '' ? ExchangeRate::base() : mb_strtoupper(Value::latin($currency));

        if (! array_key_exists($code, Format::currencyOptions())) {
            throw RowProblem::because(__('imports.errors.bad_currency', ['value' => $currency]));
        }

        if ($code === ExchangeRate::base()) {
            return ['currency' => $code, 'fx_rate' => null];
        }

        $number = str_replace(',', '.', Value::latin($rate));

        if (! is_numeric($number) || (float) $number <= 0) {
            throw RowProblem::because(__('imports.errors.missing_rate', ['currency' => $code]));
        }

        return ['currency' => $code, 'fx_rate' => $number];
    }

    /**
     * Read here so the preview says it, and for everybody: the manager
     * may write in a closed month, but only with a reason for each
     * movement, and a file has nowhere to put one (P12.11).
     */
    private static function open(string $date, string $cell): void
    {
        if (PeriodLock::covers($date)) {
            throw RowProblem::because(__('imports.errors.closed_month', ['value' => $cell]));
        }
    }
}
