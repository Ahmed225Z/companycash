<?php

namespace App\Imports;

use RuntimeException;

/**
 * Something wrong with one row, said in the words the reader will see
 * next to its number.
 *
 * It is an exception and not a return value for one reason: the category
 * on a row is resolved several levels deep, and a path that cannot be
 * walked has to stop being walked. Everything else about a row is
 * collected rather than thrown — see `RowParser`, which catches this and
 * puts it in the list with the rest, so a row with a bad date *and* an
 * unknown category says both at once instead of hiding one behind the
 * other.
 */
class RowProblem extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public static function unknownCategory(string $path): self
    {
        return new self(__('imports.errors.unknown_category', ['path' => $path]));
    }

    public static function ambiguousCategory(string $name): self
    {
        return new self(__('imports.errors.ambiguous_category', ['name' => $name]));
    }

    public static function tooDeep(string $path, int $max): self
    {
        return new self(__('imports.errors.too_deep', ['path' => $path, 'max' => (string) $max]));
    }
}
