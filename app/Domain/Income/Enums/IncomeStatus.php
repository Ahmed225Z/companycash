<?php

namespace App\Domain\Income\Enums;

/**
 * Whether a movement has reached the reports.
 *
 * §12's two values, and §7's reading of them: a collection above the
 * approval threshold "waits for approval" and is not in the figures until
 * the manager approves it. Everything else goes straight in.
 *
 * Which of the two a movement gets is App\Domain\Income\Services\Approval's
 * answer, from the threshold on the day it was collected. With no
 * threshold set nothing waits, and every movement is approved.
 */
enum IncomeStatus: string
{
    /** Recorded, waiting for the manager (§7). */
    case Draft = 'draft';

    /** In the figures. */
    case Approved = 'approved';

    public function label(): string
    {
        return __('enums.income_status.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label()])
            ->all();
    }
}
