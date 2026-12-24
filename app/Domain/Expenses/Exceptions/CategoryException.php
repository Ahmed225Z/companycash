<?php

namespace App\Domain\Expenses\Exceptions;

use App\Domain\Expenses\Models\ExpenseCategory;
use RuntimeException;

/**
 * A change to a category the system owns rather than a person.
 *
 * "ديون معدومة" and "مصروفات من رأس المال" are written into by the
 * receivables and the capital screens (§7, §8), and a report that reads
 * them reads them by their place in the tree. Renaming one, moving it or
 * deleting it would not be an edit — it would be a module quietly losing
 * the category it posts to. So the four verbs that change a category's
 * identity refuse, and the categories screen does not offer them in the
 * first place; this is the backstop behind that.
 *
 * The refusal covers the whole row and not only the name, which is what
 * §3-6 asks for in four words: بتتولد تلقائي، ما تتعدلش يدوي. A system
 * category is the system's — what it is called, where it sits, what it
 * is watched against, and whether it exists at all.
 */
class CategoryException extends RuntimeException
{
    public static function systemCategory(ExpenseCategory $category): self
    {
        return new self(__('categories.errors.system_category', ['name' => $category->name]));
    }
}
