<?php

namespace App\Domain\Expenses\Exceptions;

use RuntimeException;

/**
 * A limit that is configured wrongly.
 *
 * Overspending never raises one of these: passing a maximum is a warning
 * the system shows, never an error that stops a save. These are only for
 * limits that cannot be stored sensibly in the first place.
 */
class LimitException extends RuntimeException
{
    public static function overlappingOverride(): self
    {
        return new self(__('limits.errors.overlapping_override'));
    }

    public static function backwardsPeriod(): self
    {
        return new self(__('limits.errors.backwards_period'));
    }

    public static function minAboveMax(): self
    {
        return new self(__('limits.errors.min_above_max'));
    }
}
