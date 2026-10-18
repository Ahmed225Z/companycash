<?php

namespace App\Domain\Expenses\Exceptions;

use RuntimeException;

/**
 * An expense that cannot be stored as written.
 *
 * Note what is not here: going over a limit. That is a warning the system
 * shows, never a reason to refuse a save.
 */
class ExpenseException extends RuntimeException
{
    public static function nonPositiveAmount(): self
    {
        return new self(__('expenses.errors.non_positive_amount'));
    }

    public static function missingCategory(): self
    {
        return new self(__('expenses.errors.missing_category'));
    }
}
