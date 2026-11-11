<?php

namespace App\Backups;

use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * What a backup is made of: three tables, column by column, and what kind
 * of value each column holds.
 *
 * This is the format. Not a schema dump and not a list of `$fillable` —
 * those describe what a form may write, and a backup is about what the
 * database holds, which is a longer list: the ids, the timestamps, and
 * the `deleted_at` that is the difference between a backup and a copy of
 * what happens to be on screen (D-055).
 *
 * The same map is read in both directions. `Backup` runs a database row
 * through `read()` on the way out and `Restore` runs the decoded JSON row
 * through it on the way back in, so a value cannot come out of the file in
 * a shape the table would not have given it. That is what makes the
 * round-trip exact rather than nearly exact: the two sides are not two
 * readings of the format, they are one.
 *
 * The kinds exist because the drivers disagree. MySQL hands a DATE back as
 * `2026-10-31` and SQLite hands back whatever string was written into it;
 * a decimal comes back as a string from one and can arrive as a float from
 * the other. Normalising here means a backup taken on a developer's SQLite
 * and restored onto the server's MySQL is the same file either way round.
 */
final class Shape
{
    public const INT = 'int';

    public const TEXT = 'text';

    public const BOOL = 'bool';

    public const MONEY = 'money';

    public const DATE = 'date';

    public const TIME = 'time';

    /**
     * Every table a backup carries, and the kind of each of its columns.
     *
     * The order is the order the rows are written in the file and the order
     * they go back into the database: categories first because everything
     * else points at them.
     *
     * @var array<string, array<string, string>>
     */
    public const TABLES = [
        'expense_categories' => [
            'id' => self::INT,
            'parent_id' => self::INT,
            'name_ar' => self::TEXT,
            'name_en' => self::TEXT,
            'slug' => self::TEXT,
            'code' => self::TEXT,
            'description' => self::TEXT,
            'icon' => self::TEXT,
            'color' => self::TEXT,
            'type' => self::TEXT,
            'min_limit' => self::MONEY,
            'max_limit' => self::MONEY,
            'limit_period' => self::TEXT,
            'limit_includes_children' => self::BOOL,
            'is_active' => self::BOOL,
            'sort_order' => self::INT,
            // Kept rather than recalculated. CategoryTreeService is the one
            // owner of these two, and the figures in the file came from it;
            // working them out a second time on the way back in would make
            // the restore a second owner (D-055).
            'depth' => self::INT,
            'path' => self::TEXT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
            'deleted_at' => self::TIME,
        ],

        'category_limit_overrides' => [
            'id' => self::INT,
            'expense_category_id' => self::INT,
            'period_start' => self::DATE,
            'period_end' => self::DATE,
            'min_limit' => self::MONEY,
            'max_limit' => self::MONEY,
            'reason' => self::TEXT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        'expenses' => [
            'id' => self::INT,
            'expense_category_id' => self::INT,
            'title' => self::TEXT,
            'amount' => self::MONEY,
            'currency' => self::TEXT,
            'spent_at' => self::DATE,
            'payment_method' => self::TEXT,
            'reference' => self::TEXT,
            'beneficiary' => self::TEXT,
            'notes' => self::TEXT,
            // The path, not the file. See D-055: a receipt is on the private
            // disk and a JSON backup does not carry it.
            'attachment_path' => self::TEXT,
            'created_by' => self::INT,
            'updated_by' => self::INT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
            'deleted_at' => self::TIME,
        ],
    ];

    /**
     * The columns of one table, in the order the format writes them.
     *
     * @return list<string>
     */
    public static function columns(string $table): array
    {
        return array_keys(self::TABLES[$table]);
    }

    /**
     * One row, read into the shape the format keeps it in.
     *
     * Takes a database row or a decoded JSON row and answers the same way
     * for both. A column that is not there at all reads as null, which is
     * how a file written by an older version of the format still restores:
     * what it does not carry is what the column had no value for.
     *
     * @param  array<string, mixed>|object  $row
     * @return array<string, mixed>
     */
    public static function read(string $table, array|object $row): array
    {
        $row = (array) $row;

        $values = [];

        foreach (self::TABLES[$table] as $column => $kind) {
            $values[$column] = self::value($row[$column] ?? null, $kind);
        }

        return $values;
    }

    /**
     * Null stays null in every kind: an expense with no reference and an
     * override with no reason are not an empty string and not a zero.
     */
    private static function value(mixed $value, string $kind): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($kind) {
            self::INT => (int) $value,
            self::BOOL => (bool) $value,
            self::MONEY => Money::of($value),
            self::DATE => Carbon::parse($value)->toDateString(),
            self::TIME => Carbon::parse($value)->toDateTimeString(),
            default => (string) $value,
        };
    }
}
