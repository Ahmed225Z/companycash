<?php

namespace App\Imports;

/**
 * One row of the file, read: either an expense ready to be recorded, or
 * the reasons it is not one.
 *
 * The same object is what the preview shows and what the import writes,
 * which is the point. A dry run is not a second, lighter reading of the
 * file that happens to agree with the real one most of the time — it is
 * the real one with nothing to write to (D-057). So a row that the
 * preview showed as good cannot turn out to be bad on confirmation, and
 * the twenty rows on screen are twenty rows that would go in.
 *
 * `cells` is there for the screen alone: the mapped values as text, in
 * field order, so the preview table shows what the file says next to what
 * the importer made of it.
 */
final readonly class Draft
{
    /**
     * @param  array<string, mixed>  $attributes  as CreateExpense takes them
     * @param  array<string, string>  $cells  field value => the file's own text
     * @param  list<string>  $errors  every reason this row is not an expense
     */
    public function __construct(
        public int $number,
        public array $attributes,
        public array $cells,
        public ?string $categoryPath,
        public bool $newCategory,
        public array $errors,
    ) {}

    /**
     * The same row, refused after it was read.
     */
    public function refused(string $reason): self
    {
        return new self(
            $this->number, $this->attributes, $this->cells, $this->categoryPath, $this->newCategory,
            [...$this->errors, $reason],
        );
    }

    public function ok(): bool
    {
        return $this->errors === [];
    }

    /**
     * The row's problems as one line, for the error file and the list on
     * the preview.
     */
    public function reason(): string
    {
        return implode(__('imports.errors.separator'), $this->errors);
    }
}
