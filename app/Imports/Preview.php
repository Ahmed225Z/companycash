<?php

namespace App\Imports;

/**
 * The dry run: what the file holds, what would go in, and what would not.
 *
 * Nothing in here was written. The whole file was parsed — every row, not
 * the twenty on screen — because the number the reader needs before they
 * agree to anything is how many rows are wrong in the *file*, and a count
 * taken from the first page would be a count of the first page.
 *
 * The sample is the first twenty rows the specification asks for, and it
 * is the first twenty as they stand rather than the first twenty good
 * ones: the reader is checking that the columns line up, and a preview
 * that quietly skipped the broken rows would be showing them a file they
 * do not have.
 */
final readonly class Preview
{
    /**
     * @param  list<Draft>  $sample  the first rows, as the screen shows them
     * @param  list<Draft>  $failures  every row that would not go in
     * @param  list<string>  $newCategories  the paths the import would add
     */
    public function __construct(
        public int $rows,
        public int $valid,
        public int $invalid,
        public array $sample,
        public array $failures,
        public array $newCategories,
        public ?Reconciliation $reconciliation = null,
    ) {}

    public function clean(): bool
    {
        return $this->invalid === 0;
    }

    public function newCategoryCount(): int
    {
        return count($this->newCategories);
    }
}
