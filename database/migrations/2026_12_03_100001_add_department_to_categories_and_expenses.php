<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P12.3 — a department on every expense, and the category that suggests
 * it.
 *
 * Two columns and one rule between them: a category names where its
 * spending usually belongs, and an expense carries the department it
 * actually belonged to. The suggestion is the category's, the answer is
 * the movement's — somebody buying a laptop for the photographer files
 * it under the photography team however the category usually reads.
 *
 * The column on the expense is NOT NULL, and that is the acceptance
 * criterion written into the schema rather than hoped for: a profit per
 * department (P14.4) with an "unfiled" bucket in it is not a profit per
 * department. CreateExpense fills it from the category when the movement
 * does not name one, so nothing has to ask.
 *
 * The rows already recorded are filed rather than left behind. They take
 * their category's department where this migration knows one, and the
 * shared department where it does not — which is the truth about them:
 * the tree they sit under is the generic one, Appendix B replaces it in
 * P12.4, and an expense from before anybody was asked which team it was
 * for belongs to all of them until somebody says otherwise.
 */
return new class extends Migration
{
    /**
     * Where the starting tree's branches belong.
     *
     * Keyed by the category's slug, and the branches beneath one follow
     * it — the tree is read down by `path`, so twenty lines file
     * forty-one categories. A root comes before the branches that
     * disagree with it, because each line overwrites the subtree under
     * the one above.
     *
     * Frozen on purpose: this is the tree as it stood the day this
     * migration was written, not the tree as the seeder plants it today.
     * P12.4 replaces that seeder outright, and a migration that reads it
     * would be a migration that stops running the week after.
     *
     * @var array<string, string>
     */
    private const STARTING_TREE = [
        'electricity' => 'shared',
        'water' => 'shared',
        'rent' => 'shared',
        'government-fees' => 'administration',
        'internet-telecom' => 'shared',
        'subscriptions' => 'programming',
        'subscriptions-cloud-services' => 'hosting',
        'subscriptions-developer-tools-figma' => 'branding',
        'advances' => 'administration',
        'salaries' => 'administration',
        'salaries-engineering' => 'programming',
        'salaries-marketing-team' => 'sales-marketing',
        'maintenance' => 'shared',
        'transport' => 'shared',
        'hospitality' => 'administration',
        'marketing' => 'sales-marketing',
        'marketing-paid-ads' => 'google-ads',
        'marketing-content-design' => 'social-media',
        'tools-equipment' => 'shared',
        'miscellaneous' => 'shared',
    ];

    public function up(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            // A suggestion, so it may be absent: a category nobody has
            // decided about yet hands the question to the expense, which
            // falls back to the shared department.
            $table->foreignId('default_department_id')
                ->nullable()
                ->after('type')
                ->constrained('departments')
                ->nullOnDelete();
        });

        Schema::table('expenses', function (Blueprint $table) {
            // Nullable for as long as this migration takes to fill it.
            $table->foreignId('department_id')
                ->nullable()
                ->after('expense_category_id')
                ->constrained('departments')
                ->restrictOnDelete();

            // The reading P14.4 is built on: one department over one
            // period. Same shape as the category index beside it.
            $table->index(['department_id', 'spent_at']);
        });

        $this->fileCategories();
        $this->fileExpenses();

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            // In this order, and not the other way round: on MySQL the
            // composite index is the one holding the foreign key up, so
            // dropping it first is refused (error 1553).
            $table->dropForeign(['department_id']);
            $table->dropIndex(['department_id', 'spent_at']);
            $table->dropColumn('department_id');
        });

        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_department_id');
        });
    }

    /**
     * Give every branch of the starting tree the department it belongs
     * to, roots first and the rest by inheritance.
     */
    private function fileCategories(): void
    {
        $departments = DB::table('departments')->pluck('id', 'slug');

        foreach (self::STARTING_TREE as $slug => $department) {
            $id = $departments->get($department);
            $node = DB::table('expense_categories')->where('slug', $slug)->first(['id', 'path']);

            if ($id === null || $node === null) {
                continue;
            }

            /*
             * The category and everything under it. `path` holds the ids
             * of every ancestor and not just the parent, so what a child
             * of this node carries is this node's own path with its id on
             * the end — the same figure ExpenseCategory::branch_path
             * works out. Matching on the id alone would have filed the
             * node and left its children where they were, which is
             * exactly what a mid-tree line like "cloud services" is here
             * to do.
             */
            $branch = ($node->path === null || $node->path === '')
                ? (string) $node->id
                : $node->path.'/'.$node->id;

            DB::table('expense_categories')
                ->where(fn ($query) => $query
                    ->where('id', $node->id)
                    ->orWhere('path', $branch)
                    ->orWhere('path', 'like', $branch.'/%')
                )
                ->update(['default_department_id' => $id]);
        }
    }

    /**
     * Every expense takes its category's department, or the shared one.
     *
     * In two statements rather than a row at a time: this is the table
     * that grows, and the only thing each row needs is already beside it
     * in the category it points at.
     */
    private function fileExpenses(): void
    {
        $shared = DB::table('departments')->where('is_shared', true)->value('id')
            ?? DB::table('departments')->orderBy('id')->value('id');

        if ($shared === null) {
            return;
        }

        DB::table('expenses')->whereNull('department_id')->update([
            'department_id' => DB::raw(
                '(select default_department_id from expense_categories'
                .' where expense_categories.id = expenses.expense_category_id)'
            ),
        ]);

        DB::table('expenses')->whereNull('department_id')->update(['department_id' => $shared]);
    }
};
