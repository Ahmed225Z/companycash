<?php

namespace App\Support;

/**
 * Exact two-decimal arithmetic for every figure in the system.
 *
 * Amounts move around as strings and are added with bcmath. Floats are not
 * used for money: 0.1 + 0.2 is not 0.3 in binary, and a dashboard that is
 * a cent out on a yearly total is a dashboard nobody trusts.
 */
class Money
{
    public const SCALE = 2;

    public const ZERO = '0.00';

    /**
     * Bring a value from the database, a form or a sum into canonical form.
     *
     * A numeric string is kept exact. A float — which is what SQLite hands
     * back from SUM() — is rounded to the cent, because its error sits
     * around 1e-13 and truncating it would turn 3.00 into 2.99.
     */
    public static function of(int|float|string|null $value): string
    {
        if ($value === null) {
            return self::ZERO;
        }

        if (is_string($value) && preg_match('/^-?\d+(\.\d{1,'.self::SCALE.'})?$/', $value) === 1) {
            return bcadd($value, '0', self::SCALE);
        }

        return sprintf('%.'.self::SCALE.'F', (float) $value);
    }

    public static function add(int|float|string|null $a, int|float|string|null $b): string
    {
        return bcadd(self::of($a), self::of($b), self::SCALE);
    }

    public static function subtract(int|float|string|null $a, int|float|string|null $b): string
    {
        return bcsub(self::of($a), self::of($b), self::SCALE);
    }

    /**
     * @param  iterable<int|float|string|null>  $amounts
     */
    public static function sum(iterable $amounts): string
    {
        $total = self::ZERO;

        foreach ($amounts as $amount) {
            $total = self::add($total, $amount);
        }

        return $total;
    }

    public static function multiply(int|float|string|null $amount, int|float|string $factor): string
    {
        return bcmul(self::of($amount), (string) $factor, self::SCALE);
    }

    /**
     * To the nearest pound, half a pound up: 4,696.80 is 4,697.00 and
     * 2,512.50 is 2,513.00 — the user's own answer for the figures the
     * income engine works out (D-083). Half rounds away from zero on both
     * sides, so a refund rounds the way its charge did.
     */
    public static function toPound(int|float|string|null $amount): string
    {
        $amount = self::of($amount);
        $half = str_starts_with($amount, '-') ? '-0.5' : '0.5';

        return bcadd(bcadd($amount, $half, 0), '0', self::SCALE);
    }

    /**
     * Divide, returning zero rather than an error when the divisor is zero —
     * an average over nothing is nothing, not a crash on the dashboard.
     */
    public static function divide(int|float|string|null $amount, int|float|string $divisor): string
    {
        if (self::isZero($divisor)) {
            return self::ZERO;
        }

        return bcdiv(self::of($amount), (string) $divisor, self::SCALE);
    }

    /**
     * -1, 0 or 1 — the sign of $a minus $b, to the cent.
     */
    public static function compare(int|float|string|null $a, int|float|string|null $b): int
    {
        return bccomp(self::of($a), self::of($b), self::SCALE);
    }

    public static function isZero(int|float|string|null $amount): bool
    {
        return self::compare($amount, self::ZERO) === 0;
    }

    public static function isPositive(int|float|string|null $amount): bool
    {
        return self::compare($amount, self::ZERO) > 0;
    }

    public static function greaterThan(int|float|string|null $a, int|float|string|null $b): bool
    {
        return self::compare($a, $b) > 0;
    }

    public static function max(int|float|string|null $a, int|float|string|null $b): string
    {
        return self::greaterThan($a, $b) ? self::of($a) : self::of($b);
    }

    /**
     * What share of $whole is $part, as a percentage.
     *
     * Returned as a float because this feeds progress bars and labels, not
     * further money arithmetic. A share of nothing is 0.
     */
    public static function percentOf(int|float|string|null $part, int|float|string|null $whole): float
    {
        if (self::isZero($whole)) {
            return 0.0;
        }

        return round((float) bcmul(bcdiv(self::of($part), self::of($whole), 6), '100', 4), 2);
    }
}
