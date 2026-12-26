<?php

namespace App\Domain\Income\Exceptions;

use RuntimeException;

/**
 * A refusal the person recording a collection is meant to read.
 *
 * The same reading as ExpenseException's: the schema cannot say "greater
 * than zero" on both MySQL and SQLite, and an id that points at nothing
 * is a foreign key error — true, and useless to whoever is looking at the
 * form. So the rules that decide whether a movement is a movement at all
 * are checked in the action and refused in a sentence.
 *
 * The rate is the one worth pausing on. §2's sixth principle is that an
 * amount in another currency is recorded with its rate and the system
 * stores both; a dollar with no rate is therefore not a movement missing
 * a field, it is a figure the system cannot convert and must not guess —
 * the last recorded rate is a *suggestion* the form offers (P12.6), never
 * an answer the action fills in behind somebody's back.
 */
class IncomeException extends RuntimeException
{
    public static function nonPositiveAmount(): self
    {
        return new self(__('income.errors.amount'));
    }

    public static function missingClient(): self
    {
        return new self(__('income.errors.client'));
    }

    public static function missingService(): self
    {
        return new self(__('income.errors.service'));
    }

    public static function missingAccount(): self
    {
        return new self(__('income.errors.account'));
    }

    public static function missingRate(string $currency): self
    {
        return new self(__('income.errors.rate', ['currency' => $currency]));
    }

    public static function anotherReceivable(): self
    {
        return new self(__('income.errors.receivable'));
    }

    public static function invalidCost(): self
    {
        return new self(__('income.errors.cost'));
    }
}
