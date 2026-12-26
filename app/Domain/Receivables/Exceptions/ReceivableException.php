<?php

namespace App\Domain\Receivables\Exceptions;

use App\Domain\Receivables\Models\Receivable;
use RuntimeException;

class ReceivableException extends RuntimeException
{
    public static function nonPositiveAmount(): self
    {
        return new self(__('receivables.errors.amount'));
    }

    public static function belowPaid(Receivable $receivable): self
    {
        return new self(__('receivables.errors.below_paid', ['paid' => money($receivable->paid_egp)]));
    }

    public static function closed(): self
    {
        return new self(__('receivables.errors.closed'));
    }

    public static function hasPayments(Receivable $receivable, int $count): self
    {
        return new self(__('receivables.errors.has_payments', [
            'description' => $receivable->description,
            'count' => $count,
        ]));
    }

    public static function anotherClient(): self
    {
        return new self(__('receivables.errors.another_client'));
    }
}
