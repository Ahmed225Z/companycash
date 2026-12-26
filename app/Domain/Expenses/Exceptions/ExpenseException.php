<?php

namespace App\Domain\Expenses\Exceptions;

use RuntimeException;

/**
 * An expense that cannot be stored as written.
 *
 * Note what is not here: going over a limit. That is a warning the system
 * shows, never a reason to refuse a save.
 */
class ExpenseException extends RuntimeException
{
    public static function nonPositiveAmount(): self
    {
        return new self(__('expenses.errors.non_positive_amount'));
    }

    public static function missingCategory(): self
    {
        return new self(__('expenses.errors.missing_category'));
    }

    /**
     * No department could be worked out for this expense.
     *
     * Not a field somebody forgot: the category suggests one and the
     * shared department answers when it does not, so this is the system
     * having no departments at all — which the schema says cannot
     * happen, said out loud rather than left to a database error.
     */
    /**
     * One of the branches another module posts to is in the trash.
     */
    public static function categoryTrashed(string $name): self
    {
        return new self(__('expenses.errors.category_trashed', ['name' => $name]));
    }

    public static function missingDepartment(): self
    {
        return new self(__('expenses.errors.missing_department'));
    }

    /**
     * No account could be worked out for this expense.
     *
     * The same shape as the department above it, and for the same
     * reason: the default account answers when the movement names none,
     * so this is the system having no accounts at all.
     */
    public static function missingAccount(): self
    {
        return new self(__('expenses.errors.missing_account'));
    }

    /**
     * An expense another module raised, being edited by hand.
     *
     * A written-off receivable, a payroll run or a repeating expense
     * posts the row and keeps the decision behind it (system_source).
     * Editing the row by hand would leave the two disagreeing, with the
     * decision still saying one figure and the ledger another — so the
     * way to change it is to change the decision.
     */
    public static function systemGenerated(): self
    {
        return new self(__('expenses.errors.system_generated'));
    }
}
