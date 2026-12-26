<?php

namespace App\Domain\Approvals\Enums;

/**
 * Whether a movement has reached the reports.
 *
 * §12's two values, for both sides of the ledger: a movement above its
 * side's approval threshold waits, and is in no figure until somebody who
 * may approve it does. Everything else goes straight in.
 *
 * Which of the two a movement gets is App\Domain\Approvals\Services\
 * Approval's answer. With no threshold set nothing waits.
 */
enum ApprovalStatus: string
{
    /** Recorded, waiting for approval (§7). */
    case Draft = 'draft';

    /** In the figures. */
    case Approved = 'approved';

    public function label(): string
    {
        return __('enums.approval_status.'.$this->value);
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
