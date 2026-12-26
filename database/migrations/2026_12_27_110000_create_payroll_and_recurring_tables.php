<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 14: the month's payroll and the advances against it (§9), and
 * the templates that raise an expense or a receivable on their day.
 *
 * An advance is not a table. It is the expense §9 says it is, with two
 * more facts on it: the month it comes out of the salary, and — once it
 * has — the payroll line that took it (D-089).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_sheets', function (Blueprint $table) {
            $table->id();
            $table->date('month')->unique();
            $table->string('status', 20)->default('draft');
            $table->foreignId('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('is_imported')->default(false);
            $table->timestamps();
        });

        Schema::create('payroll_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_sheet_id')->constrained('payroll_sheets')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();

            foreach (['salary', 'bonus', 'commission', 'deduction', 'advance'] as $figure) {
                $table->decimal($figure, 15, 2)->default(0);
            }

            $table->string('note', 255)->nullable();
            $table->foreignId('import_batch_id')->nullable()->constrained('import_batches')->nullOnDelete();
            $table->timestamps();

            $table->unique(['payroll_sheet_id', 'employee_id']);
        });

        Schema::table('expenses', function (Blueprint $table) {
            // §3-7: the beneficiary of a salary or an advance is a person
            // in the employees table and not a word.
            $table->foreignId('employee_id')->nullable()->after('beneficiary')->constrained('employees')->restrictOnDelete();
            // The month an advance comes out of; null on anything else.
            $table->date('advance_month')->nullable()->after('employee_id');
            // The payroll line an expense was raised by, or an advance
            // was settled on.
            $table->foreignId('payroll_line_id')->nullable()->after('advance_month')->constrained('payroll_lines')->nullOnDelete();
        });

        Schema::create('recurring_templates', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('frequency', 20);
            $table->string('title', 255);
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('EGP');
            $table->foreignId('expense_category_id')->nullable()->constrained('expense_categories')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->string('beneficiary', 150)->nullable();
            $table->foreignId('client_id')->nullable()->constrained('clients')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            // The day it started, which is the day of the month it keeps:
            // stepping from the last date would turn the 31st into the
            // 28th for good after one February.
            $table->date('starts_on');
            $table->date('next_on');
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'next_on']);
        });

        foreach (['expenses', 'receivables'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('recurring_template_id')->nullable()->constrained('recurring_templates')->nullOnDelete();
            });
        }

        Schema::table('services', function (Blueprint $table) {
            // §10-أ's recurring income: packages, hosting, maintenance.
            $table->boolean('is_recurring')->default(false)->after('net_rule');
        });

        DB::table('services')->whereIn('code', ['smm', 'hosting'])->update(['is_recurring' => true]);

        Schema::table('client_sources', function (Blueprint $table) {
            // Which marketing category pays for the channel (§10).
            $table->foreignId('expense_category_id')->nullable()->after('name_en')
                ->constrained('expense_categories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('client_sources', fn (Blueprint $table) => $table->dropConstrainedForeignId('expense_category_id'));
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('is_recurring'));

        foreach (['expenses', 'receivables'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('recurring_template_id'));
        }

        Schema::dropIfExists('recurring_templates');

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payroll_line_id');
            $table->dropColumn('advance_month');
            $table->dropConstrainedForeignId('employee_id');
        });

        Schema::dropIfExists('payroll_lines');
        Schema::dropIfExists('payroll_sheets');
    }
};
