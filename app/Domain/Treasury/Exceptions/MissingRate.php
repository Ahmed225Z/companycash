<?php

namespace App\Domain\Treasury\Exceptions;

use RuntimeException;

/**
 * An amount in another currency with no rate to turn it into pounds.
 */
class MissingRate extends RuntimeException
{
    public static function of(string $currency): self
    {
        return new self(__('income.errors.rate', ['currency' => $currency]));
    }
}
