<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P12.4 — the three columns Appendix B's tree needs to mean anything.
 *
 * `expense_categories.is_system` marks the two categories other modules
 * write into and nobody edits: a receivable written off (§7) and a cost
 * paid out of capital (§8). The flag is on the category rather than read
 * off its slug, for the same reason the shared department is a flag —
 * a name is renameable and a rule hanging off one is a rule that breaks
 * the day somebody renames it.
 *
 * `expenses.system_source` says which module wrote a row, and is null for
 * everything a person typed. `expenses.is_capital_funded` is the mark
 * §8 asks for: a cost paid straight out of capital is still a cost of
 * the company, so it stays in the expenses and in the reports, and this
 * column is how "صافي وضع الشركة" tells the two apart.
 *
 * Both of those are the expense's own, not the category's: the same
 * category takes money from the company's account one month and from a
 * partner's capital the next, and it is the payment that differs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->boolean('is_system')->default(false)->after('type');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->boolean('is_capital_funded')->default(false)->after('payment_method');

            // Null means a person recorded it, which is almost every row.
            // The three values are the three modules that write expenses
            // without anybody typing them: §7, P14.1 and P14.5.
            $table->enum('system_source', ['bad_debt', 'payroll', 'recurring'])
                ->nullable()
                ->after('is_capital_funded');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn(['is_capital_funded', 'system_source']);
        });

        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropColumn('is_system');
        });
    }
};
