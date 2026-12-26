<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 13: the money that is neither income nor an expense (§8), the
 * money that has not come in yet (§7), and the mark an imported row
 * carries so a whole batch can be taken back (§11).
 *
 * One table for the four kinds of capital movement rather than the two
 * §12 sketches: an asset bought and a deposit made carry the same eight
 * columns, arrive in the same import template, and move the same account
 * balance (D-087).
 */
return new class extends Migration
{
    private const BATCHED = ['expenses', 'income_entries'];

    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            // Were enums of what the first import knew. Strings now: the
            // templates are a PHP enum, and "cancelled" is a new end.
            $table->string('type', 40)->change();
            $table->string('status', 20)->default('pending')->change();

            // The reconciliation of §11, as it stood when it was imported.
            $table->json('reconciliation')->nullable()->after('errors');
        });

        foreach (self::BATCHED as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if ($name === 'expenses') {
                    $table->boolean('is_imported')->default(false)->after('attachment_path');
                }

                // Not in the backup: the batches are not in it either, and
                // an id that means another file here would cancel the
                // wrong rows. The mark itself (is_imported) travels.
                $table->foreignId('import_batch_id')->nullable()->constrained('import_batches')->nullOnDelete();
            });
        }

        Schema::table('clients', function (Blueprint $table) {
            // «إجمالي مستورد»: the client a monthly total hangs on.
            $table->boolean('is_system')->default(false)->after('status');
        });

        Schema::create('capital_movements', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->date('moved_at');
            // The owner or partner of a deposit, the item of an asset.
            $table->string('party', 150)->nullable();
            $table->string('description', 255);
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('EGP');
            $table->decimal('fx_rate', 12, 4)->default(1);
            $table->decimal('amount_egp', 15, 2);
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->boolean('is_imported')->default(false);
            $table->foreignId('import_batch_id')->nullable()->constrained('import_batches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['type', 'moved_at']);
        });

        Schema::create('receivables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->string('description', 255);
            $table->date('due_at');
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('EGP');
            $table->decimal('fx_rate', 12, 4)->default(1);
            $table->decimal('amount_egp', 15, 2);
            // Kept, and owned by ReceivableLedger::recount alone.
            $table->decimal('paid_egp', 15, 2)->default(0);
            $table->string('status', 20)->default('open');
            $table->foreignId('bad_debt_expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->date('written_off_at')->nullable();
            $table->boolean('is_imported')->default(false);
            $table->foreignId('import_batch_id')->nullable()->constrained('import_batches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'due_at']);
        });

        Schema::table('income_entries', function (Blueprint $table) {
            // The column has been waiting for its table since P12.9.
            $table->foreign('receivable_id')->references('id')->on('receivables')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('income_entries', fn (Blueprint $table) => $table->dropForeign(['receivable_id']));

        Schema::dropIfExists('receivables');
        Schema::dropIfExists('capital_movements');

        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('is_system'));

        foreach (self::BATCHED as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropConstrainedForeignId('import_batch_id');

                if ($name === 'expenses') {
                    $table->dropColumn('is_imported');
                }
            });
        }

        Schema::table('import_batches', fn (Blueprint $table) => $table->dropColumn('reconciliation'));
    }
};
