<?php

namespace App\Exports;

/**
 * Something that can produce a sheet, and say how big it will be before
 * it does.
 *
 * The two methods are the whole of the contract, and the first exists for
 * one reason: the decision to answer now or to queue has to be made
 * before a row is read. `rowCount()` is a count query; `sheet()` is the
 * work. A builder is handed to a job as it stands, so it holds the
 * filters it was built with and nothing that cannot survive the trip —
 * no models, no collections, no open query builders.
 */
interface SheetBuilder
{
    /**
     * How many rows the sheet will hold, counted by the database.
     */
    public function rowCount(): int;

    public function sheet(): Sheet;
}
