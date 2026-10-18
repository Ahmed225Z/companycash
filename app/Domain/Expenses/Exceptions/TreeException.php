<?php

namespace App\Domain\Expenses\Exceptions;

use App\Domain\Expenses\Models\ExpenseCategory;
use RuntimeException;

/**
 * A move that would break the category tree.
 *
 * Messages are translated: these surface straight to the user in the
 * categories screen, not just in a log.
 */
class TreeException extends RuntimeException
{
    public static function selfParent(ExpenseCategory $category): self
    {
        return new self(__('categories.errors.self_parent', ['name' => $category->name]));
    }

    public static function cycle(ExpenseCategory $category, ExpenseCategory $parent): self
    {
        return new self(__('categories.errors.cycle', [
            'name' => $category->name,
            'parent' => $parent->name,
        ]));
    }

    public static function tooDeep(int $max): self
    {
        return new self(__('categories.errors.too_deep', ['max' => $max + 1]));
    }

    public static function subtreeTooDeep(ExpenseCategory $category, int $max): self
    {
        return new self(__('categories.errors.subtree_too_deep', [
            'name' => $category->name,
            'max' => $max + 1,
        ]));
    }

    public static function foreignSibling(): self
    {
        return new self(__('categories.errors.foreign_sibling'));
    }
}
