<?php

namespace App\Exports;

use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use Illuminate\Support\Collection;

/**
 * The tree read once, so a sheet can name a category per row for free.
 *
 * Written for the same reason the expenses table keeps a lookup of its
 * own: `$expense->category->name` is a query per row, and the branch
 * above it is a query per ancestor on top of that. Ten thousand rows out
 * of a file is where that stops being a slow screen and starts being a
 * timeout. The tree is a few dozen rows and bounded by MAX_DEPTH, so it
 * is read whole, once per sheet, however many expenses it names.
 *
 * The separator is the one the specification gives the importer —
 * `Advances > Ahmed Ashraf` — so a path this writes out is a path P8.4
 * can read back in without a second convention to keep in step.
 */
final readonly class CategoryNames
{
    public const SEPARATOR = ' > ';

    /**
     * @param  Collection<int, ExpenseCategory>  $categories  keyed by id
     */
    private function __construct(public Collection $categories) {}

    public static function read(CategoryTreeService $tree): self
    {
        return new self($tree->flat()->keyBy('id'));
    }

    public function get(int $id): ?ExpenseCategory
    {
        return $this->categories->get($id);
    }

    /**
     * The category's own name, in the language being read.
     */
    public function name(?int $id): string
    {
        return $id === null ? '' : ($this->get($id)?->name ?? '');
    }

    /**
     * The branch above a category: `Rent > Cairo office`, empty at a root.
     */
    public function parents(?int $id): string
    {
        $category = $id === null ? null : $this->get($id);

        if ($category === null) {
            return '';
        }

        return collect($category->ancestorIds())
            ->map(fn (int $ancestor) => $this->get($ancestor)?->name)
            ->filter()
            ->implode(self::SEPARATOR);
    }

    /**
     * The whole path down to the category, itself included.
     */
    public function path(?int $id): string
    {
        $parents = $this->parents($id);
        $name = $this->name($id);

        return $parents === '' ? $name : $parents.self::SEPARATOR.$name;
    }
}
