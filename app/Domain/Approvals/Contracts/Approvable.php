<?php

namespace App\Domain\Approvals\Contracts;

use DateTimeInterface;

/**
 * A movement that may have to wait: a collection or an expense.
 *
 * The row carries `status`, `approved_by` and `approved_at`; these three
 * answers are what App\Domain\Approvals\Services\Approval needs from it.
 */
interface Approvable
{
    /** The dated setting holding this side's threshold. */
    public static function approvalSetting(): string;

    /** The figure compared with the threshold, in pounds. */
    public function approvalAmount(): string;

    /** The day the threshold is read on: the movement's own. */
    public function approvalDate(): DateTimeInterface;

    /** Whether another module's decision already stands behind it. */
    public function approvedElsewhere(): bool;
}
