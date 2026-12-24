<?php

namespace App\Domain\Periods\Exceptions;

use App\Support\Format;
use DateTimeInterface;
use RuntimeException;

/**
 * A refusal that comes from a month being closed, or from closing one.
 *
 * `needsReason` separates the two ways a movement is refused: the person
 * may not touch the month at all, or they may and have not said why. A
 * form shows the first against the date and the second against the reason.
 */
class PeriodException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $needsReason = false)
    {
        parent::__construct($message);
    }

    public static function closed(DateTimeInterface|string $date): self
    {
        return new self(__('periods.errors.closed', ['month' => self::name($date)]));
    }

    public static function reasonRequired(DateTimeInterface|string $date): self
    {
        return new self(__('periods.errors.reason', ['month' => self::name($date)]), needsReason: true);
    }

    public static function notOver(DateTimeInterface|string $date): self
    {
        return new self(__('periods.errors.not_over', ['month' => self::name($date)]));
    }

    public static function alreadyClosed(DateTimeInterface|string $date): self
    {
        return new self(__('periods.errors.already_closed', ['month' => self::name($date)]));
    }

    public static function waiting(DateTimeInterface|string $date, int $count): self
    {
        return new self(trans_choice('periods.errors.waiting', $count, [
            'month' => self::name($date),
            'count' => Format::number($count),
        ]));
    }

    private static function name(DateTimeInterface|string $date): string
    {
        return Format::monthYear($date);
    }
}
