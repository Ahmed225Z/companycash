<?php

namespace App\Backups;

use App\Support\AnalyticsCache;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * A backup, put back.
 *
 * This is a replacement, not a merge: what is in the file is what the
 * three tables hold afterwards, ids included. That is the only reading of
 * "restore" that answers the question somebody restoring actually has —
 * put it back the way it was — and it is what lets the ids in the file
 * stand, so an expense still points at the category it was filed under
 * without anything having to be matched up by name (D-055).
 *
 * Merging a backup into a database that already holds data is a different
 * operation with different questions (which copy wins, what counts as the
 * same row), and it is the import in P8.4, not this.
 *
 * Nothing is written outside the transaction and nothing is checked inside
 * it: the file is read, the categories it is missing are found, and the
 * whole thing is refused before a row is touched. A restore either happens
 * or does not happen.
 *
 * The rows go back through the query builder rather than through the
 * models, so no observer fires: the file already carries `depth`, `path`
 * and the timestamps, and a restore that let the tree service recalculate
 * them would be restoring something slightly other than what was taken.
 * The two caches those observers would have cleared are cleared here
 * instead, once, at the end.
 */
class Restore
{
    /** How many rows go into the database in one statement. */
    private const CHUNK = 500;

    public function fromJson(string $json): RestoreSummary
    {
        $document = json_decode($json, true);

        if (! is_array($document)) {
            throw InvalidBackup::unreadable();
        }

        return $this->from($document);
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public function from(array $document): RestoreSummary
    {
        if (($document['format'] ?? null) !== Backup::FORMAT) {
            throw InvalidBackup::unsupportedFormat($document['format'] ?? null);
        }

        $categories = $this->flatten($document['categories'] ?? []);
        $overrides = $this->rows('category_limit_overrides', $document['limit_overrides'] ?? []);
        $expenses = $this->accountable($this->rows('expenses', $document['expenses'] ?? []));
        $settings = $this->settings($document['settings'] ?? []);

        $this->check($categories, $overrides, $expenses);

        DB::transaction(function () use ($categories, $overrides, $expenses, $settings) {
            $this->wipe();

            // Categories first and in the order they were flattened, so a
            // parent is always in the table before its children.
            $this->fill('expense_categories', $categories);
            $this->fill('category_limit_overrides', $overrides);
            $this->fill('expenses', $expenses);
            $this->fill('settings', $settings);
        });

        Settings::flush();
        AnalyticsCache::bump();

        return new RestoreSummary(
            categories: count($categories),
            expenses: count($expenses),
            limitOverrides: count($overrides),
            settings: count($settings),
        );
    }

    /**
     * The tree, as rows: each node before the ones under it.
     *
     * @param  array<int, mixed>  $nodes
     * @return list<array<string, mixed>>
     */
    private function flatten(array $nodes): array
    {
        $rows = [];

        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            $rows[] = Shape::read('expense_categories', $node);

            $children = $node['children'] ?? [];

            if (is_array($children)) {
                $rows = array_merge($rows, $this->flatten($children));
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return list<array<string, mixed>>
     */
    private function rows(string $table, array $rows): array
    {
        return array_values(array_map(
            fn (array $row) => Shape::read($table, $row),
            array_filter($rows, 'is_array'),
        ));
    }

    /**
     * Expenses, with the accounts they name read against the ones here.
     *
     * Users are not in a backup — they are not this system's data, they are
     * who is allowed into it — so a backup restored onto another
     * installation names ids that mean somebody else there, or nobody at
     * all. An unknown id is dropped rather than kept: "nobody recorded" is
     * true, and "recorded by whoever holds id 3 here" is not (D-055).
     *
     * @param  list<array<string, mixed>>  $expenses
     * @return list<array<string, mixed>>
     */
    private function accountable(array $expenses): array
    {
        $users = DB::table('users')->pluck('id')->flip();

        return array_map(function (array $expense) use ($users) {
            foreach (['created_by', 'updated_by'] as $column) {
                if ($expense[$column] !== null && ! $users->has($expense[$column])) {
                    $expense[$column] = null;
                }
            }

            return $expense;
        }, $expenses);
    }

    /**
     * The settings, as the rows that table keeps.
     *
     * Only what was actually stored. A setting nobody has ever saved is not
     * in a backup and does not need to be: its value is the default in
     * Settings::DEFAULTS, which lives in the code and not in the data.
     *
     * @param  array<string, mixed>  $settings
     * @return list<array<string, mixed>>
     */
    private function settings(array $settings): array
    {
        $now = now()->toDateTimeString();

        $rows = [];

        foreach ($settings as $key => $value) {
            $rows[] = [
                'key' => (string) $key,
                'value' => json_encode($value, JSON_UNESCAPED_UNICODE),
                'group' => Settings::GROUPS[$key] ?? 'general',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        return $rows;
    }

    /**
     * Refuse a file whose rows point at categories it does not carry.
     *
     * @param  list<array<string, mixed>>  $categories
     * @param  list<array<string, mixed>>  $overrides
     * @param  list<array<string, mixed>>  $expenses
     */
    private function check(array $categories, array $overrides, array $expenses): void
    {
        $known = array_flip(array_column($categories, 'id'));

        foreach ([$overrides, $expenses] as $rows) {
            foreach ($rows as $row) {
                if (! isset($known[$row['expense_category_id']])) {
                    throw InvalidBackup::missingCategory((int) $row['expense_category_id']);
                }
            }
        }

        foreach ($categories as $category) {
            if ($category['parent_id'] !== null && ! isset($known[$category['parent_id']])) {
                throw InvalidBackup::missingCategory((int) $category['parent_id']);
            }
        }
    }

    /**
     * Everything the backup is responsible for, in the order the foreign
     * keys allow it to go.
     *
     * What is not here is as deliberate as what is: the activity log and
     * the import batches are the record of what was done to the data, not
     * the data, and a restore that wiped them would erase the evidence of
     * the very mistake it is being run to undo.
     */
    private function wipe(): void
    {
        DB::table('expenses')->delete();
        DB::table('category_limit_overrides')->delete();
        DB::table('expense_categories')->delete();
        DB::table('settings')->delete();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function fill(string $table, array $rows): void
    {
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}
