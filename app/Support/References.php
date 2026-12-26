<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * How many rows point at one, across the tables that may.
 *
 * Every one of these keys is `restrictOnDelete`, so the database would
 * refuse the delete by itself — with a sentence about a foreign key. This
 * is what lets an action refuse it first, in words and with a number.
 *
 * The trashed ones count: a row in the trash is a row that can come back,
 * and it has to find what it was filed under.
 */
final class References
{
    /**
     * @param  list<string>  $tables
     */
    public static function count(string $column, int $id, array $tables): int
    {
        $count = 0;

        foreach ($tables as $table) {
            $count += DB::table($table)->where($column, $id)->count();
        }

        return $count;
    }
}
