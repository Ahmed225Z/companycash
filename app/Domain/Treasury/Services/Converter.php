<?php

namespace App\Domain\Treasury\Services;

use App\Domain\Treasury\Exceptions\MissingRate;
use App\Domain\Treasury\Models\ExchangeRate;
use App\Support\Money;

/**
 * Principle 6 for the movements that are not income: the amount in its
 * own currency, the rate of the day, and the pounds, all three stored.
 */
final class Converter
{
    /**
     * @return array{currency: string, fx_rate: string, amount_egp: string}
     *
     * @throws MissingRate
     */
    public static function columns(string $amount, ?string $currency, int|float|string|null $rate): array
    {
        $currency = $currency ?: ExchangeRate::base();

        if ($currency === ExchangeRate::base()) {
            $rate = '1';
        } elseif ($rate === null || ! is_numeric($rate) || (float) $rate <= 0) {
            throw MissingRate::of($currency);
        }

        $rate = number_format((float) $rate, 4, '.', '');

        return [
            'currency' => $currency,
            'fx_rate' => $rate,
            'amount_egp' => Money::multiply($amount, $rate),
        ];
    }
}
