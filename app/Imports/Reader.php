<?php

namespace App\Imports;

/**
 * A file on the disk, turned into a Table.
 *
 * One method, and it may throw `UnreadableFile` — which is the whole of
 * what a reader is allowed to decide. Whether a cell is a date, whether
 * an amount is positive and whether a category exists are not questions
 * about the file's format, and a reader that answered them would be a
 * second parser.
 */
interface Reader
{
    /**
     * @throws UnreadableFile
     */
    public function read(string $path): Table;
}
