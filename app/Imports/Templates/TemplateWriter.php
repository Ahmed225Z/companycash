<?php

namespace App\Imports\Templates;

use App\Imports\RowProblem;

/**
 * One template: what a row of it means, and how it is written.
 *
 * Every row is written through the action the screen uses, so a file
 * cannot put anything in the system that a person could not. The preview
 * calls the very same method and is rolled back — which is why it knows
 * about the client that would be made and the month that is already there
 * (TemplateImporter).
 */
abstract class TemplateWriter
{
    /** Whether an earlier import's month and service may be written over. */
    protected bool $replace = false;

    /** @var array<string, string> what would have to be replaced, by its key */
    protected array $conflicts = [];

    /** @var list<string> */
    protected array $newClients = [];

    /**
     * @param  array<string, string>  $cells
     *
     * @throws RowProblem or whatever the action it calls refuses with
     */
    abstract public function write(array $cells, int $batch): void;

    /**
     * What this row adds to the file's side of the reconciliation, or
     * nothing where it cannot be read.
     *
     * @param  array<string, string>  $cells
     * @return array{0: string, 1: string, 2: string}|null month, group, amount
     */
    abstract public function figure(array $cells): ?array;

    /**
     * The system's side, for the months the file is about.
     *
     * @param  list<string>  $months
     * @return array<string, array<string, string>>
     */
    abstract public function system(array $months): array;

    /**
     * @return array<string, string> group key => label
     */
    abstract public function labels(): array;

    /**
     * What makes two rows of the file the same row.
     *
     * @param  array<string, string>  $cells
     */
    public function signature(array $cells): string
    {
        return mb_strtolower(implode('|', $cells));
    }

    public function replacing(bool $replace): static
    {
        $this->replace = $replace;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function conflicts(): array
    {
        return array_values($this->conflicts);
    }

    /**
     * @return list<string>
     */
    public function newClients(): array
    {
        return array_values(array_unique($this->newClients));
    }

    /**
     * Rows of a query of month, group and total, as system() hands them
     * back.
     *
     * @param  iterable<object>  $rows
     * @return array<string, array<string, string>>
     */
    protected function tabulate(iterable $rows): array
    {
        $table = [];

        foreach ($rows as $row) {
            $table[(string) $row->month][(string) $row->label] = (string) $row->total;
        }

        return $table;
    }
}
