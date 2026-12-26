<?php

namespace App\Backups;

use App\Domain\Catalog\Enums\NetRule;
use App\Domain\Periods\Models\PeriodLock;
use App\Domain\Treasury\Models\Account;
use App\Support\AnalyticsCache;
use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A backup, put back.
 *
 * This is a replacement, not a merge: what is in the file is what those
 * tables hold afterwards, ids included. That is the only reading of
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

    /**
     * The income module's base data, in the order the foreign keys allow
     * it to go in: the lists first, then the clients that name a channel,
     * then the rates that name nothing.
     *
     * @var list<string>
     */
    private const BASE_DATA = [
        'client_sources',
        'services',
        'direct_cost_types',
        'direct_cost_type_service',
        'clients',
        'exchange_rates',
    ];

    /**
     * The tables the format has always carried, emptied whether or not
     * the file lists them — a restore of the expense ledger replaces the
     * expense ledger, and a file with no expenses in it is a company that
     * had none.
     *
     * Everything else is replaced only where the file carries it, which
     * is what lets a backup written before this phase still restore.
     *
     * @var list<string>
     */
    private const ALWAYS = [
        'expenses',
        'category_limit_overrides',
        'expense_categories',
        'settings',
    ];

    /**
     * The order the tables are emptied in: every child before its parent.
     *
     * One list rather than a sequence of calls, because the order is the
     * whole content of the method that reads it — a cost line before its
     * collection, a collection before the client it names, and the
     * accounts last of all, since both ledgers stand on them.
     *
     * @var list<string>
     */
    private const WIPE_ORDER = [
        'income_direct_costs',
        'income_entries',
        'receivables',
        'expenses',
        'recurring_templates',
        'payroll_lines',
        'payroll_sheets',
        'capital_movements',
        'employee_departments',
        'employees',
        'client_sources',
        'category_limit_overrides',
        'expense_categories',
        'clients',
        'direct_cost_type_service',
        'direct_cost_types',
        'services',
        'exchange_rates',
        'accounts',
        'period_locks',
        'settings',
    ];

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

        $carried = $this->carried($document);

        $accounts = $this->rows('accounts', $document['accounts'] ?? []);
        $categories = $this->suggested($this->flatten($document['categories'] ?? []));
        $overrides = $this->rows('category_limit_overrides', $document['limit_overrides'] ?? []);
        $expenses = $this->filed($this->accountable(
            $this->banked($document['expenses'] ?? [], $accounts)
        ));
        $settings = $this->settings($document['settings'] ?? []);

        // The income side: the base data every collection points at, and
        // then the ledger itself (P12.9).
        $base = [];

        foreach (self::BASE_DATA as $table) {
            $base[$table] = $this->rows($table, $document[$table] ?? []);
        }

        $base['services'] = $this->delivered($base['services']);
        $base['clients'] = $this->sold($base['clients']);

        $books = [];

        foreach (Shape::BOOKS as $table) {
            $books[$table] = $this->rows($table, $document[$table] ?? []);
        }

        [$base, $books, $expenses] = $this->bound($base, $books, $expenses, $categories, $accounts);

        $entries = $this->collected(
            $this->rows('income_entries', $document['income_entries'] ?? []),
            $accounts,
            $books['employees'],
            $books['receivables'],
        );
        $costs = $this->accounted($this->rows('income_direct_costs', $document['income_direct_costs'] ?? []), $accounts);
        $history = $this->dated($this->rows('settings_history', $document['settings_history'] ?? []), $base + $books, $carried);

        $locks = $this->closed($this->rows('period_locks', $document['period_locks'] ?? []));

        $this->check($categories, $overrides, $expenses);
        $this->checkLedger($base, $entries, $costs);
        $this->checkBooks($base, $books);
        $this->checkItStands($carried);

        DB::transaction(function () use ($carried, $accounts, $categories, $overrides, $expenses, $settings, $base, $books, $entries, $costs, $history, $locks) {
            $this->wipe($carried);

            // The accounts first, because the expenses name one; then the
            // categories in the order they were flattened, so a parent is
            // always in the table before its children.
            $this->fill('accounts', $accounts);
            $this->fill('expense_categories', $categories);
            $this->fill('category_limit_overrides', $overrides);
            $this->fill('settings', $settings);

            // Then the income side, in the order its foreign keys allow:
            // the lists, the clients, and the ledger on top of them.
            foreach (self::BASE_DATA as $table) {
                $this->fill($table, $base[$table]);
            }

            // The people, the payroll and the templates before the
            // expenses that name them; the receivables after, because a
            // debt written off names its expense.
            foreach (array_diff(Shape::BOOKS, ['receivables']) as $table) {
                $this->fill($table, $books[$table]);
            }

            $this->fill('expenses', $expenses);
            $this->fill('receivables', $books['receivables']);

            $this->fill('income_entries', $entries);
            $this->fill('income_direct_costs', $costs);

            $this->fill('period_locks', $locks);

            // Last, because a line of it belongs to a service above it.
            $this->fill('settings_history', $history);

            // The flag on each collection follows the months closed here.
            // A file from before P12.11 carries none, so the months this
            // installation has closed stay closed over what it put back.
            PeriodLock::query()->get()->each->mark(true);
        });

        PeriodLock::forget();

        Settings::flush();
        AnalyticsCache::bump();

        return new RestoreSummary(
            accounts: count($accounts),
            categories: count($categories),
            expenses: count($expenses),
            limitOverrides: count($overrides),
            settings: count($settings),
            clients: count($base['clients']),
            incomeEntries: count($entries),
            incomeCosts: count($costs),
        );
    }

    /**
     * The nullable ids of phases 13 and 14, read against what will exist
     * when the restore is done: the file's own rows where it carries the
     * table, and the ones here where it does not.
     *
     * An id that means nothing is cleared, or falls back to the shared
     * department and the default account where the column cannot be empty
     * — the reading every other id in this class is given.
     *
     * @param  array<string, list<array<string, mixed>>>  $base
     * @param  array<string, list<array<string, mixed>>>  $books
     * @param  list<array<string, mixed>>  $expenses
     * @param  list<array<string, mixed>>  $categories
     * @param  list<array<string, mixed>>  $accounts
     * @return array{array<string, list<array<string, mixed>>>, array<string, list<array<string, mixed>>>, list<array<string, mixed>>}
     */
    private function bound(array $base, array $books, array $expenses, array $categories, array $accounts): array
    {
        $ids = fn (array $rows): Collection => collect($rows)->pluck('id')->flip();
        $here = fn (string $table): Collection => DB::table($table)->pluck('id')->flip();
        [$catalogue, $default] = $this->catalogue($accounts);

        $users = $here('users');
        $departments = $here('departments');
        $shared = $this->sharedDepartment();
        $tree = $ids($categories);
        $employees = $books['employees'] === [] ? $here('employees') : $ids($books['employees']);
        $lines = $ids($books['payroll_lines']);
        $templates = $ids($books['recurring_templates']);
        $spent = $ids($expenses);

        $read = function (array $rows, array $rules): array {
            foreach ($rows as $i => $row) {
                foreach ($rules as $column => [$known, $otherwise]) {
                    if (($row[$column] ?? null) === null ? $otherwise !== null : ! $known->has($row[$column])) {
                        $rows[$i][$column] = $otherwise;
                    }
                }
            }

            return $rows;
        };

        $by = ['created_by' => [$users, null], 'updated_by' => [$users, null]];
        $account = [$catalogue, $default];

        $base['client_sources'] = $read($base['client_sources'], ['expense_category_id' => [$tree, null]]);

        // Not in a file from before P13: no client was a system one, and
        // no service had been marked as coming round every month.
        foreach (['clients' => 'is_system', 'services' => 'is_recurring'] as $table => $flag) {
            foreach ($base[$table] as $i => $row) {
                $base[$table][$i][$flag] ??= false;
            }
        }

        $books['employees'] = $read($books['employees'], ['user_id' => [$users, null]]);
        $books['employee_departments'] = $read($books['employee_departments'], ['department_id' => [$departments, $shared]]);
        $books['payroll_sheets'] = $read($books['payroll_sheets'], ['approved_by' => [$users, null], 'account_id' => [$catalogue, null]]);
        $books['payroll_lines'] = $read($books['payroll_lines'], ['department_id' => [$departments, $shared]]);
        $books['recurring_templates'] = $read($books['recurring_templates'], [
            'created_by' => [$users, null],
            'department_id' => [$departments, null],
            'account_id' => [$catalogue, null],
        ]);
        $books['capital_movements'] = $read($books['capital_movements'], $by + [
            'department_id' => [$departments, null],
            'account_id' => $account,
        ]);
        $books['receivables'] = $read($books['receivables'], $by + [
            'bad_debt_expense_id' => [$spent, null],
            'recurring_template_id' => [$templates, null],
        ]);

        $expenses = array_map(
            fn (array $expense) => ['is_imported' => $expense['is_imported'] ?? false] + $expense,
            $read($expenses, [
                'employee_id' => [$employees, null],
                'payroll_line_id' => [$lines, null],
                'recurring_template_id' => [$templates, null],
            ]),
        );

        return [$base, $books, $expenses];
    }

    /**
     * Refuse a file whose payroll or receivables name somebody it left
     * out, before a row is touched — checkLedger's reading.
     *
     * @param  array<string, list<array<string, mixed>>>  $base
     * @param  array<string, list<array<string, mixed>>>  $books
     */
    private function checkBooks(array $base, array $books): void
    {
        $needs = [
            ['employee_departments', 'employee_id', 'employees'],
            ['payroll_lines', 'payroll_sheet_id', 'payroll_sheets'],
            ['payroll_lines', 'employee_id', 'employees'],
            ['recurring_templates', 'client_id', 'clients'],
            ['recurring_templates', 'service_id', 'services'],
            ['receivables', 'client_id', 'clients'],
            ['receivables', 'service_id', 'services'],
        ];

        foreach ($needs as [$table, $column, $owner]) {
            $known = array_flip(array_column($books[$owner] ?? $base[$owner] ?? [], 'id'));

            foreach ($books[$table] as $row) {
                if ($row[$column] !== null && ! isset($known[$row[$column]])) {
                    throw InvalidBackup::missingRow($owner, (int) $row[$column]);
                }
            }
        }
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
            foreach (['created_by', 'updated_by', 'approved_by'] as $column) {
                if ($expense[$column] !== null && ! $users->has($expense[$column])) {
                    $expense[$column] = null;
                }
            }

            // A file from before D-085: every expense in it was in the
            // figures already.
            $expense['status'] ??= 'approved';

            return $expense;
        }, $expenses);
    }

    /**
     * The closed months, with who closed each one read the same way.
     *
     * @param  list<array<string, mixed>>  $locks
     * @return list<array<string, mixed>>
     */
    private function closed(array $locks): array
    {
        $users = DB::table('users')->pluck('id')->flip();

        return array_map(function (array $lock) use ($users) {
            if ($lock['locked_by'] !== null && ! $users->has($lock['locked_by'])) {
                $lock['locked_by'] = null;
            }

            return $lock;
        }, $locks);
    }

    /**
     * Categories, with the department each one suggests read against the
     * ones here. An id this installation does not have is cleared, which
     * is a category that suggests nothing — see filed() below.
     *
     * @param  list<array<string, mixed>>  $categories
     * @return list<array<string, mixed>>
     */
    private function suggested(array $categories): array
    {
        $departments = DB::table('departments')->pluck('id')->flip();

        return array_map(function (array $category) use ($departments) {
            if (! $departments->has($category['default_department_id'])) {
                $category['default_department_id'] = null;
            }

            // A file written before P12.4 carries no such column, and
            // Shape reads what is not there as null. Not a system
            // category, then — which is also the truth about a tree that
            // predates the two of them.
            $category['is_system'] ??= false;

            return $category;
        }, $categories);
    }

    /**
     * Expenses, with the departments they name read against the ones here.
     *
     * The nine departments arrive with the schema rather than in the file
     * (see Shape::TABLES), so a backup from an installation that has a
     * tenth names an id that means nothing here. That expense is filed
     * under the shared department rather than refused: the column cannot
     * be empty, "shared" is the answer the system gives when nobody has
     * said otherwise, and a backup is being restored because something
     * has already gone wrong — it is not the moment to lose the row.
     *
     * The categories' own suggestion is read the same way, and may be
     * cleared: a category with no department is a question the expense
     * answers.
     *
     * @param  list<array<string, mixed>>  $expenses
     * @return list<array<string, mixed>>
     */
    private function filed(array $expenses): array
    {
        $departments = DB::table('departments')->pluck('id')->flip();
        $shared = $this->sharedDepartment();

        return array_map(function (array $expense) use ($departments, $shared) {
            if ($expense['department_id'] === null || ! $departments->has($expense['department_id'])) {
                $expense['department_id'] = $shared;
            }

            // Same reading as is_system above: an older file does not
            // carry the column, and a row from before there was anything
            // to mark was paid out of company money like all the rest.
            $expense['is_capital_funded'] ??= false;

            return $expense;
        }, $expenses);
    }

    /**
     * Expenses, with the account each one came out of.
     *
     * Three kinds of file reach this, and all three have to come out
     * holding an account that exists, because the column is NOT NULL:
     *
     *  - A file from today: it carries both the accounts and an
     *    `account_id` on every expense, and the id stands.
     *  - A file from before P12.5: it carries a `payment_method` instead,
     *    and the word is translated through the map the account rows
     *    themselves publish (Account::LEGACY_METHODS) — "card" lands on
     *    the card, "نقدي" on the safe. That is the same mapping the
     *    migration made, so restoring an old backup and migrating an old
     *    database agree.
     *  - A file from an installation whose accounts this one does not
     *    have, or that names none at all: the expense goes to the default
     *    account rather than being refused. A backup is being restored
     *    because something has already gone wrong; it is not the moment
     *    to lose the row.
     *
     * Reads the raw rows rather than Shape's, because the legacy column
     * is not in the format any more and Shape only answers for what is.
     *
     * @param  array<int, mixed>  $rows
     * @param  list<array<string, mixed>>  $accounts  the ones in the file
     * @return list<array<string, mixed>>
     */
    private function banked(array $rows, array $accounts): array
    {
        [$catalogue, $default] = $this->catalogue($accounts);

        // slug => id, for reading a payment method word back.
        $bySlug = $catalogue->flip();

        $expenses = [];

        foreach (array_filter($rows, 'is_array') as $row) {
            $expense = Shape::read('expenses', $row);

            if ($expense['account_id'] === null) {
                $expense['account_id'] = $this->legacyAccount($row['payment_method'] ?? null, $bySlug);
            }

            if (! $catalogue->has($expense['account_id'])) {
                $expense['account_id'] = $default;
            }

            $expenses[] = $expense;
        }

        return $expenses;
    }

    /**
     * The account a payment method used to mean, or nothing.
     *
     * The stored value and not a label: a backup carries the column as
     * the database held it, so the only five words that can arrive here
     * are the five the old enum had. `other` is not among the mapped
     * ones — the system has no "somewhere else" any more, so those rows
     * fall through to the default like the ones that named nothing.
     *
     * @param  Collection<string, int>  $bySlug
     */
    private function legacyAccount(mixed $method, Collection $bySlug): ?int
    {
        $method = mb_strtolower(trim((string) $method));

        if ($method === '') {
            return null;
        }

        foreach (Account::LEGACY_METHODS as $slug => $words) {
            if (in_array($method, $words, true)) {
                return $bySlug->get($slug);
            }
        }

        return null;
    }

    /**
     * Which tables this file is responsible for.
     *
     * A key that is there at all, even holding an empty list: that is the
     * difference between "this company has no clients" and "this file was
     * written before there were clients", and the two have to be answered
     * differently. The first replaces the table with nothing; the second
     * leaves it alone.
     *
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    private function carried(array $document): array
    {
        $tables = [];

        foreach (array_keys(Shape::TABLES) as $table) {
            if (array_key_exists(Shape::key($table), $document)) {
                $tables[] = $table;
            }
        }

        return $tables;
    }

    /**
     * Services, with the team each one names read against the ones here.
     *
     * The same reading as an expense's department (see filed): the nine
     * teams arrive with the schema and not in the file, so a service from
     * an installation with a tenth names an id that means nothing here.
     * It is filed under the shared team rather than refused, because the
     * column cannot be empty and a service nobody can read a profit from
     * is still a service the income points at.
     *
     * @param  list<array<string, mixed>>  $services
     * @return list<array<string, mixed>>
     */
    private function delivered(array $services): array
    {
        if ($services === []) {
            return [];
        }

        $departments = DB::table('departments')->pluck('id')->flip();
        $shared = $this->sharedDepartment();

        return array_map(function (array $service) use ($departments, $shared) {
            if ($service['department_id'] === null || ! $departments->has($service['department_id'])) {
                $service['department_id'] = $shared;
            }

            // A file written before P12.9 carries no rule, and Shape
            // reads what is not there as null. The amount as it is, then,
            // which is §6-أ's default and the truth about a service from
            // before the rule existed.
            $service['net_rule'] ??= NetRule::AsIs->value;

            return $service;
        }, $services);
    }

    /**
     * Clients, with the account that sold to them read against the users
     * here, and the channel they came from against the file's own list.
     *
     * The salesperson is a user, and users are not in a backup for the
     * reason accountable() gives: an unknown id is cleared rather than
     * confused with whoever holds that id here. The channel is in the
     * file, so a client pointing at one the file does not carry is a file
     * contradicting itself — but the column is nullable and a client
     * with no channel is an ordinary client, so it is cleared rather than
     * refused. Nothing is lost that the file still held.
     *
     * @param  list<array<string, mixed>>  $clients
     * @return list<array<string, mixed>>
     */
    private function sold(array $clients): array
    {
        if ($clients === []) {
            return [];
        }

        $users = DB::table('users')->pluck('id')->flip();

        return array_map(function (array $client) use ($users) {
            if ($client['sales_user_id'] !== null && ! $users->has($client['sales_user_id'])) {
                $client['sales_user_id'] = null;
            }

            return $client;
        }, $clients);
    }

    /**
     * Collections, with the account, the salesperson and the two users
     * each one names read against what is here.
     *
     * Three readings and each one already has a precedent in this class:
     * the account falls back to the default (banked), the users are
     * cleared where they are not ours (accountable), and the employee is
     * cleared the same way — the employees are not in the file until P14,
     * so an id from another installation means somebody else here.
     *
     * The four computed figures are not touched. They were worked out
     * with the rates of the day they were filed, and §15-4 is the whole
     * reason they are columns: working them out again here would be
     * working them out with today’s settings.
     *
     * @param  list<array<string, mixed>>  $entries
     * @param  list<array<string, mixed>>  $accounts  the ones in the file
     * @return list<array<string, mixed>>
     */
    private function collected(array $entries, array $accounts, array $staff, array $receivables): array
    {
        if ($entries === []) {
            return [];
        }

        [$catalogue, $default] = $this->catalogue($accounts);

        $users = DB::table('users')->pluck('id')->flip();
        $employees = $staff === [] ? DB::table('employees')->pluck('id')->flip() : collect($staff)->pluck('id')->flip();
        $receivables = collect($receivables)->pluck('id')->flip();

        return array_map(function (array $entry) use ($catalogue, $default, $users, $employees, $receivables) {
            if ($entry['receivable_id'] !== null && ! $receivables->has($entry['receivable_id'])) {
                $entry['receivable_id'] = null;
            }

            if (! $catalogue->has($entry['account_id'])) {
                $entry['account_id'] = $default;
            }

            if ($entry['sales_employee_id'] !== null && ! $employees->has($entry['sales_employee_id'])) {
                $entry['sales_employee_id'] = null;
            }

            foreach (['created_by', 'updated_by', 'approved_by'] as $column) {
                if ($entry[$column] !== null && ! $users->has($entry[$column])) {
                    $entry[$column] = null;
                }
            }

            return $entry;
        }, $entries);
    }

    /**
     * Cost lines, with the account each one was paid from read the same
     * way.
     *
     * @param  list<array<string, mixed>>  $costs
     * @param  list<array<string, mixed>>  $accounts  the ones in the file
     * @return list<array<string, mixed>>
     */
    private function accounted(array $costs, array $accounts): array
    {
        if ($costs === []) {
            return [];
        }

        [$catalogue, $default] = $this->catalogue($accounts);

        return array_map(function (array $cost) use ($catalogue, $default) {
            if (! $catalogue->has($cost['account_id'])) {
                $cost['account_id'] = $default;
            }

            return $cost;
        }, $costs);
    }

    /**
     * The dated rates, narrowed to the ones this file is responsible for.
     *
     * `settings_history` is the one table holding rows that belong to
     * several others (D-080), so it is not replaced wholesale. A line
     * belongs to the company, or to a row in some other table — and the
     * file may put that row back or may not. Shape::HISTORY_OWNERS is the
     * list of the ones it can, and a line whose owner is not on it is
     * left in the file and out of the database: an employee’s commission
     * travels in every backup already and is put back on the day the
     * employees themselves are (P14).
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, list<array<string, mixed>>>  $base
     * @param  list<string>  $carried
     * @return list<array<string, mixed>>
     */
    private function dated(array $lines, array $base, array $carried): array
    {
        if ($lines === []) {
            return [];
        }

        // owner table => the ids the file carries for it, as a lookup.
        $owners = [];

        foreach (Shape::HISTORY_OWNERS as $type => $table) {
            if ($table === null) {
                continue;
            }

            $owners[$type] = in_array($table, $carried, true)
                ? array_flip(array_column($base[$table] ?? [], 'id'))
                : null;
        }

        $kept = [];

        foreach ($lines as $line) {
            $type = (string) $line['subject_type'];

            if (! array_key_exists($type, Shape::HISTORY_OWNERS)) {
                continue;
            }

            // The company’s own rates: every file carries them.
            if (Shape::HISTORY_OWNERS[$type] === null) {
                $kept[] = $line;

                continue;
            }

            if ($owners[$type] !== null && isset($owners[$type][$line['subject_id']])) {
                $kept[] = $line;
            }
        }

        return $kept;
    }

    /**
     * The accounts the ids on a row are read against, and the one that
     * answers for a row naming none.
     *
     * The file’s own list where it carries one, and this installation’s
     * where it does not — which is also the list that is about to be left
     * alone.
     *
     * @param  list<array<string, mixed>>  $accounts
     * @return array{0: Collection<int, string>, 1: int|null}
     */
    private function catalogue(array $accounts): array
    {
        if ($accounts !== []) {
            $catalogue = collect($accounts)->pluck('slug', 'id');
            $marked = collect($accounts)->firstWhere('is_default', true);

            return [$catalogue, $marked['id'] ?? $catalogue->keys()->first()];
        }

        return [
            DB::table('accounts')->pluck('slug', 'id'),
            DB::table('accounts')->where('is_default', true)->value('id')
                ?? DB::table('accounts')->orderBy('id')->value('id'),
        ];
    }

    /**
     * The team an expense or a service falls back to.
     */
    private function sharedDepartment(): ?int
    {
        return DB::table('departments')->where('is_shared', true)->value('id')
            ?? DB::table('departments')->orderBy('id')->value('id');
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
     * Refuse a file whose ledger points at base data it does not carry.
     *
     * The same reading as check() above and for the same reason: a
     * collection naming a client the file left out would be a foreign key
     * error halfway through a restore, which is a true answer nobody can
     * act on. Decided here, before a row is touched.
     *
     * The nullable columns are not among these. An unknown salesperson or
     * an unknown channel is cleared, because a collection nobody sold is
     * an ordinary collection; a collection nobody paid is not a
     * collection at all.
     *
     * @param  array<string, list<array<string, mixed>>>  $base
     * @param  list<array<string, mixed>>  $entries
     * @param  list<array<string, mixed>>  $costs
     */
    private function checkLedger(array $base, array $entries, array $costs): void
    {
        $clients = array_flip(array_column($base['clients'] ?? [], 'id'));
        $services = array_flip(array_column($base['services'] ?? [], 'id'));
        $types = array_flip(array_column($base['direct_cost_types'] ?? [], 'id'));
        $collections = array_flip(array_column($entries, 'id'));

        foreach ($entries as $entry) {
            if (! isset($clients[$entry['client_id']])) {
                throw InvalidBackup::missingRow('clients', (int) $entry['client_id']);
            }

            if (! isset($services[$entry['service_id']])) {
                throw InvalidBackup::missingRow('services', (int) $entry['service_id']);
            }
        }

        foreach ($costs as $cost) {
            if (! isset($collections[$cost['income_entry_id']])) {
                throw InvalidBackup::missingRow('income_entries', (int) $cost['income_entry_id']);
            }

            if (! isset($types[$cost['cost_type_id']])) {
                throw InvalidBackup::missingRow('direct_cost_types', (int) $cost['cost_type_id']);
            }
        }

        // The links are a pairing and mean nothing without both sides.
        foreach ($base['direct_cost_type_service'] ?? [] as $link) {
            if (! isset($types[$link['direct_cost_type_id']])) {
                throw InvalidBackup::missingRow('direct_cost_types', (int) $link['direct_cost_type_id']);
            }

            if (! isset($services[$link['service_id']])) {
                throw InvalidBackup::missingRow('services', (int) $link['service_id']);
            }
        }
    }

    /**
     * Refuse a file written before the income module, onto a database
     * that has one.
     *
     * Such a file carries the accounts and says nothing about the
     * collections — and the collections stand on the accounts. Replacing
     * the one while leaving the other would be a foreign key error at
     * best and a ledger pointing at somebody else’s accounts at worst,
     * so it is refused in a sentence instead, before a row is touched.
     *
     * The way to restore such a file is to restore it onto a database
     * with no income in it, which is what it was taken from.
     *
     * @param  list<string>  $carried
     */
    private function checkItStands(array $carried): void
    {
        // The same for the books of phases 13 and 14: a file from before
        // them would take away the clients and accounts they stand on.
        // The employees alone are safe, because no table such a file
        // empties is under them.
        $standing = ['income_entries', 'receivables', 'payroll_sheets', 'recurring_templates', 'capital_movements'];

        foreach (array_diff($standing, $carried) as $table) {
            if (DB::table($table)->exists()) {
                throw InvalidBackup::missingLedger();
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
    private function wipe(array $carried): void
    {
        /*
         * A table only where the file can refill it. A backup written
         * before P12.5 says nothing about accounts, and emptying the
         * table over a file that cannot refill it would leave the system
         * with nowhere for the next expense to come out of — so that
         * file's expenses are read against the list already here. The
         * same answer serves the income module's base data, which
         * arrived with the ledger in P12.9 and is absent from every file
         * written before it.
         */
        foreach (self::WIPE_ORDER as $table) {
            if (in_array($table, self::ALWAYS, true) || in_array($table, $carried, true)) {
                DB::table($table)->delete();
            }
        }

        $this->wipeHistory($carried);
    }

    /**
     * The dated rates, emptied for the owners this file answers for.
     *
     * The company's own lines where the file carries any history at all,
     * and a table's lines where the file carries that table too. An
     * employee's commission is neither, until P14 puts the employees in
     * the file — so it stays exactly where it is, which is the only
     * answer that does not hand somebody back a payroll with no rates.
     *
     * @param  list<string>  $carried
     */
    private function wipeHistory(array $carried): void
    {
        if (! in_array('settings_history', $carried, true)) {
            return;
        }

        foreach (Shape::HISTORY_OWNERS as $type => $table) {
            if ($table === null || in_array($table, $carried, true)) {
                DB::table('settings_history')->where('subject_type', $type)->delete();
            }
        }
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
