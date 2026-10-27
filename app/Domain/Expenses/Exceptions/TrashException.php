<?php

namespace App\Domain\Expenses\Exceptions;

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
}
