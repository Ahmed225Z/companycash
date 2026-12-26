<?php

namespace App\Domain\Expenses\Exceptions;

use App\Support\Format;
use RuntimeException;

/**
 * A reason something in the trash cannot leave it the way it was asked to.
 *
 * Two kinds of refusal live here, and they are opposites: a restore that
 * would bring a row back into a place that is no longer there, and an
 * erase that would pull a row out from under something still pointing at
 * it. Both are answered with a sentence rather than a failed query — the
 * trash screen reads the same reasons up front, so the button is already
 * disabled and this is the backstop behind it.
 *
 * The last two are the permission matrix arriving on this screen (P12.1).
 * They are refusals and not 403s on purpose: the trash lists everything
 * that was deleted, so an office manager can reach a row that is older than
 * their window or a category that is the manager's — a sentence beside
 * the row is an answer, and an error page is not.
 */
class TrashException extends RuntimeException
{
    public static function categoryTrashed(): self
    {
        return new self(__('trash.errors.category_trashed'));
    }

    public static function categoryHasBranch(): self
    {
        return new self(__('trash.errors.category_has_branch'));
    }

    public static function categoryHasExpenses(): self
    {
        return new self(__('trash.errors.category_has_expenses'));
    }

    public static function outsideWindow(int $days): self
    {
        return new self(__('trash.errors.outside_window', [
            'days' => Format::number($days),
        ]));
    }

    public static function systemOwned(): self
    {
        return new self(__('trash.errors.system_owned'));
    }

    public static function notPermitted(): self
    {
        return new self(__('trash.errors.not_permitted'));
    }
}
