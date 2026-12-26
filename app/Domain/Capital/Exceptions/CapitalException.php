<?php

namespace App\Domain\Capital\Exceptions;

use RuntimeException;

class CapitalException extends RuntimeException
{
    public static function nonPositiveAmount(): self
    {
        return new self(__('capital.errors.amount'));
    }

    public static function missingAccount(): self
    {
        return new self(__('income.errors.account'));
    }
}
