<?php

namespace App\Backups;

use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * What a backup is made of: every table it carries, column by column, and
 * what kind of value each column holds.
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

    /**
     * A rate: four decimals, not two.
     *
     * An exchange rate and a §6-أ multiplier are not amounts, and
     * rounding either to the piastre would be rounding a figure that
     * every amount on the row was multiplied by. 1.1742 read back as
     * 1.17 is a cost out by piastres on every line of the year.
     */
    public const RATE = 'rate';

    /** How many places a rate keeps. */
    private const RATE_SCALE = 4;

    public const DATE = 'date';

    public const TIME = 'time';

    /**
     * The key a table is written under in the document, where it is not
     * the table's own name.
     *
     * The three the format started with were named for the reader rather
     * than for the schema, and they stay what they are: a file written
     * today has to be readable by the code that wrote it. Everything
     * added since is written under the name of its table, which is one
     * fact fewer to keep in step.
     *
     * @var array<string, string>
     */
    public const KEYS = [
        'expense_categories' => 'categories',
        'category_limit_overrides' => 'limit_overrides',
    ];

    /**
     * The tables of phases 13 and 14, parents before children, which is
     * the order they are written in and put back in.
     *
     * @var list<string>
     */
    public const BOOKS = [
        'employees',
        'employee_departments',
        'payroll_sheets',
        'payroll_lines',
        'recurring_templates',
        'capital_movements',
        'receivables',
    ];

    /**
     * Which `subject_type` of a dated setting the file is responsible
     * for, and the table that holds its owner.
     *
     * `settings_history` is the one table that holds rows belonging to
     * several others (P12.8, D-080): the company's own rates, a service's
     * tax, an employee's commission. So it cannot simply be replaced — a
     * backup that carries the services but not the employees must put the
     * services' rates back and leave the employees' alone, or a restore
     * would hand back people with no commission.
     *
     * The empty string is the company's own, which every file carries.
     * The employees arrive in P14, and on that day this is one more line
     * — not a second reading somewhere else.
     *
     * @var array<string, string|null>
     */
    public const HISTORY_OWNERS = [
        '' => null,
        'service' => 'services',
        'employee' => 'employees',
    ];

    /**
     * Every table a backup carries, and the kind of each of its columns.
     *
     * The departments are not one of them, and that is the same reading
     * as the activity log: the nine rows arrive with the schema rather
     * than with the data (see the P12.3 migration), so a restore onto a
     * rebuilt database finds them already there. What the file does
     * carry is which department each expense was filed under, and
     * Restore files a department this installation does not have under
     * the shared one rather than refusing the whole backup.
     *
     * The accounts are a table here, and the difference from the
     * departments is the point: the departments are nine and fixed, while
     * "a row per bank account" (§3-5) is a list the manager adds to. A
     * backup that carried only the five the schema plants would restore
     * the company's second bank as the default account, and every balance
     * after it would be wrong by whatever that account held (D-077).
     *
     * The order is the order the rows are written in the file and the order
     * they go back into the database: the accounts and then the categories,
     * because the expenses point at both.
     *
     * @var array<string, array<string, string>>
     */
    public const TABLES = [
        'accounts' => [
            'id' => self::INT,
            'slug' => self::TEXT,
            'name_ar' => self::TEXT,
            'name_en' => self::TEXT,
            'type' => self::TEXT,
            // Which one answers for an expense that names none. In the
            // file because a restore that lost the flag would leave the
            // system with no answer at all — see Restore::banked.
            'is_default' => self::BOOL,
            'is_active' => self::BOOL,
            'sort_order' => self::INT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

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
            // Whether this is one of the two categories another module
            // posts to. In the file because a restore that lost the flag
            // would hand the manager a deletable "bad debts" (P12.4).
            'is_system' => self::BOOL,
            'default_department_id' => self::INT,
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
            'department_id' => self::INT,
            'title' => self::TEXT,
            'amount' => self::MONEY,
            'currency' => self::TEXT,
            'spent_at' => self::DATE,
            'account_id' => self::INT,
            'is_capital_funded' => self::BOOL,
            // Which decision raised this row, where a person did not.
            'system_source' => self::TEXT,
            'status' => self::TEXT,
            'approved_by' => self::INT,
            'approved_at' => self::TIME,
            'reference' => self::TEXT,
            'beneficiary' => self::TEXT,
            'employee_id' => self::INT,
            'advance_month' => self::DATE,
            'payroll_line_id' => self::INT,
            'recurring_template_id' => self::INT,
            'is_imported' => self::BOOL,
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

        /*
         * The base data of the income module and the ledger on top of it
         * (P12.9). They arrive together on purpose: a collection points
         * at a client and a service, so a file that carried the ledger
         * without them would be a ledger whose rows mean nothing — and
         * one that carried the clients without the ledger would be a list
         * of clients nobody has ever paid.
         *
         * P12.6 wrote the reason they were left out then: the file was
         * the expense ledger, and restoring an expense ledger has no
         * business emptying the client list. The answer was never to
         * carry them separately but to carry them with the income, which
         * is this.
         *
         * Each of these is replaced only when the file actually carries
         * it, the same reading as the accounts (see Restore::wipe) — so a
         * backup written before this phase still restores, and still
         * leaves the clients where they are.
         */

        'client_sources' => [
            'id' => self::INT,
            'slug' => self::TEXT,
            'name_ar' => self::TEXT,
            'name_en' => self::TEXT,
            // Which marketing category pays for the channel (P14.6).
            'expense_category_id' => self::INT,
            'is_active' => self::BOOL,
            'sort_order' => self::INT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        'services' => [
            'id' => self::INT,
            'code' => self::TEXT,
            'name_ar' => self::TEXT,
            'name_en' => self::TEXT,
            'department_id' => self::INT,
            // How a cost on it becomes a cost (§6-أ, P12.9). In the file
            // because it decides money: a service restored as "the amount
            // as it is" would quietly stop charging the multipliers.
            'net_rule' => self::TEXT,
            'is_recurring' => self::BOOL,
            'is_active' => self::BOOL,
            'sort_order' => self::INT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        'direct_cost_types' => [
            'id' => self::INT,
            'slug' => self::TEXT,
            'name_ar' => self::TEXT,
            'name_en' => self::TEXT,
            'is_active' => self::BOOL,
            'sort_order' => self::INT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        // Which kinds of cost belong to which service. A row of its own
        // rather than a list inside the type, because that is what it is
        // in the database and a restore puts back rows.
        'direct_cost_type_service' => [
            'id' => self::INT,
            'direct_cost_type_id' => self::INT,
            'service_id' => self::INT,
        ],

        'clients' => [
            'id' => self::INT,
            'name' => self::TEXT,
            'company' => self::TEXT,
            'phone' => self::TEXT,
            'email' => self::TEXT,
            'country' => self::TEXT,
            'default_currency' => self::TEXT,
            // The account that sold to them. Read against the users here
            // on the way back in, like an expense's created_by: the users
            // are not this system's data (Restore::accountable).
            'sales_user_id' => self::INT,
            'source_id' => self::INT,
            'first_deal_at' => self::DATE,
            'status' => self::TEXT,
            'is_system' => self::BOOL,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        'exchange_rates' => [
            'id' => self::INT,
            'currency' => self::TEXT,
            // Four places, not two: this is a rate (see self::RATE).
            'rate' => self::RATE,
            'rate_date' => self::DATE,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        'income_entries' => [
            'id' => self::INT,
            'collected_at' => self::DATE,
            'client_id' => self::INT,
            'service_id' => self::INT,
            'description' => self::TEXT,
            'amount' => self::MONEY,
            'currency' => self::TEXT,
            'fx_rate' => self::RATE,
            'amount_egp' => self::MONEY,
            'account_id' => self::INT,
            'sales_employee_id' => self::INT,
            'is_tax_invoice' => self::BOOL,
            // The four figures the engine worked out. Kept and not
            // recomputed, for the reason D-055 gives about depth and
            // path, and the stronger one §15-4 gives: working them out
            // again on the way in would be working them out with today's
            // rates.
            'direct_cost_egp' => self::MONEY,
            'tax_egp' => self::MONEY,
            'net_egp' => self::MONEY,
            'receivable_id' => self::INT,
            'status' => self::TEXT,
            'approved_by' => self::INT,
            'approved_at' => self::TIME,
            'is_imported' => self::BOOL,
            'import_ref' => self::TEXT,
            // The invoice's path on the private disk (P12.10). The file
            // itself is not in the backup, for the reason D-055 gives
            // about the expenses' receipts; a file taken before P12.10
            // has no key, and reads as "no attachment".
            'attachment_path' => self::TEXT,
            'period_locked' => self::BOOL,
            'created_by' => self::INT,
            'updated_by' => self::INT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
            // The trash travels with the ledger, as the expenses' does:
            // a backup taken the day after a delete still has the row.
            'deleted_at' => self::TIME,
        ],

        'income_direct_costs' => [
            'id' => self::INT,
            'income_entry_id' => self::INT,
            'cost_type_id' => self::INT,
            'amount' => self::MONEY,
            'currency' => self::TEXT,
            'fx_rate' => self::RATE,
            'amount_egp' => self::MONEY,
            // The factor the line was worked out with, on the line.
            'multiplier_applied' => self::RATE,
            'cost_egp' => self::MONEY,
            'account_id' => self::INT,
            'vendor' => self::TEXT,
            'note' => self::TEXT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        // Phases 13 and 14. The batch a row was imported in is left out on
        // purpose: the batches are not in the file (D-087).
        'employees' => [
            'id' => self::INT,
            'user_id' => self::INT,
            'name' => self::TEXT,
            'job_title' => self::TEXT,
            'started_on' => self::DATE,
            'ended_on' => self::DATE,
            'salary' => self::MONEY,
            'is_sales' => self::BOOL,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        'employee_departments' => [
            'id' => self::INT,
            'employee_id' => self::INT,
            'department_id' => self::INT,
            'from_date' => self::DATE,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        'payroll_sheets' => [
            'id' => self::INT,
            'month' => self::DATE,
            'status' => self::TEXT,
            'account_id' => self::INT,
            'approved_by' => self::INT,
            'approved_at' => self::TIME,
            'is_imported' => self::BOOL,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        'payroll_lines' => [
            'id' => self::INT,
            'payroll_sheet_id' => self::INT,
            'employee_id' => self::INT,
            'department_id' => self::INT,
            'salary' => self::MONEY,
            'bonus' => self::MONEY,
            'commission' => self::MONEY,
            'deduction' => self::MONEY,
            'advance' => self::MONEY,
            'note' => self::TEXT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        'recurring_templates' => [
            'id' => self::INT,
            'kind' => self::TEXT,
            'frequency' => self::TEXT,
            'title' => self::TEXT,
            'amount' => self::MONEY,
            'currency' => self::TEXT,
            'expense_category_id' => self::INT,
            'department_id' => self::INT,
            'account_id' => self::INT,
            'beneficiary' => self::TEXT,
            'client_id' => self::INT,
            'service_id' => self::INT,
            'starts_on' => self::DATE,
            'next_on' => self::DATE,
            'ends_on' => self::DATE,
            'is_active' => self::BOOL,
            'created_by' => self::INT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        'capital_movements' => [
            'id' => self::INT,
            'type' => self::TEXT,
            'moved_at' => self::DATE,
            'party' => self::TEXT,
            'description' => self::TEXT,
            'amount' => self::MONEY,
            'currency' => self::TEXT,
            'fx_rate' => self::RATE,
            'amount_egp' => self::MONEY,
            'department_id' => self::INT,
            'account_id' => self::INT,
            'is_imported' => self::BOOL,
            'created_by' => self::INT,
            'updated_by' => self::INT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        'receivables' => [
            'id' => self::INT,
            'client_id' => self::INT,
            'service_id' => self::INT,
            'description' => self::TEXT,
            'due_at' => self::DATE,
            'amount' => self::MONEY,
            'currency' => self::TEXT,
            'fx_rate' => self::RATE,
            'amount_egp' => self::MONEY,
            'paid_egp' => self::MONEY,
            'status' => self::TEXT,
            'bad_debt_expense_id' => self::INT,
            'written_off_at' => self::DATE,
            'is_imported' => self::BOOL,
            'created_by' => self::INT,
            'updated_by' => self::INT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
            'recurring_template_id' => self::INT,
        ],

        // The closed months (P12.11). In the file because a restore that
        // lost them would hand back reviewed months open to be edited.
        'period_locks' => [
            'id' => self::INT,
            'month' => self::DATE,
            'locked_by' => self::INT,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],

        /*
         * The rates with a date of effect (P12.8). In the file because
         * the dated settings have no row in `settings` at all (D-080) —
         * so a backup that carried only that table would restore a
         * company whose value added tax went back to its default and
         * whose services had no tax at all.
         *
         * Not simply replaced, though: see self::HISTORY_OWNERS.
         */
        'settings_history' => [
            'id' => self::INT,
            'key' => self::TEXT,
            'subject_type' => self::TEXT,
            'subject_id' => self::INT,
            // JSON as the column holds it, not the decoded value: null is
            // a value somebody stored and "null" is how it is stored.
            'value' => self::TEXT,
            'effective_from' => self::DATE,
            'created_at' => self::TIME,
            'updated_at' => self::TIME,
        ],
    ];

    /**
     * What this table is called in the document.
     */
    public static function key(string $table): string
    {
        return self::KEYS[$table] ?? $table;
    }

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
            self::RATE => self::rate($value),
            self::DATE => Carbon::parse($value)->toDateString(),
            self::TIME => Carbon::parse($value)->toDateTimeString(),
            default => (string) $value,
        };
    }

    /**
     * A rate at its own scale, exactly as it was stored.
     *
     * An exact string stays exact and only a float is rounded, the same
     * reading as Money::of: SQLite hands a decimal back as a float on
     * some paths, and a rate that has been through one is not the figure
     * anybody typed.
     */
    private static function rate(mixed $value): string
    {
        if (is_string($value) && preg_match('/^-?\d+(\.\d{1,'.self::RATE_SCALE.'})?$/', $value) === 1) {
            return bcadd($value, '0', self::RATE_SCALE);
        }

        return sprintf('%.'.self::RATE_SCALE.'F', (float) $value);
    }
}
