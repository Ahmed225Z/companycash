<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P12.9 — the money coming in.
 *
 * The other half of the ledger. Everything the system has held until now
 * is money leaving (`expenses`); this is the table §10's "in minus out"
 * reads its first term from, and §12 lists its columns.
 *
 * Five decisions are worth the words, because each one is a question that
 * could have been answered differently:
 *
 * `collected_at` is §12's `date`, named after what the date *is*. §2's
 * fifth principle is the cash basis — "the revenue is counted in the
 * month it was actually collected", and an amount still owed is a
 * receivable and not income until it arrives — so a column called `date`
 * would be the one fact about this row somebody could misread. The
 * system names its dates after their event already: `spent_at`,
 * `rate_date`, `first_deal_at`, `started_on`. The same reading as D-078's
 * `sales_user_id`: §12 is the list of columns, not the list of names.
 *
 * The four computed figures are columns and not a view. "The system
 * computes and stores: the total, the direct costs, the tax and the net"
 * is §2's second principle word for word, and the reason is §15-4: a rate
 * that moves must not move a figure already filed. A total worked out at
 * read time is a total that changes with the settings, which is the one
 * thing the whole of P12.8 exists to prevent.
 *
 * `amount` and `currency` are what the client paid, `fx_rate` is the rate
 * typed on the day, and `amount_egp` is the two of them multiplied. All
 * four are kept because §2's sixth principle says so: the stored rate
 * never changes afterwards, so the pounds on this row are the pounds of
 * that day and not of today's dollar.
 *
 * `sales_employee_id` points at an employee and not at a user, which is
 * the other side of D-078. The client names the *account* responsible
 * (`clients.sales_user_id`), because §4's "edits their own clients" is a
 * question about whoever is reading the screen; a commission, though, is
 * owed to a person on the payroll, and the rate it is worked out with
 * belongs to the employee row (P12.7). Nulled rather than restricted when
 * an employee goes: income the company collected is income it collected,
 * whoever has since left.
 *
 * `receivable_id` has no foreign key yet, and that is not an oversight.
 * §7's receivables are P13, and a constraint on a table that does not
 * exist cannot be written; the column is here because §12 puts it here
 * and because the movement that settles an old debt has to be able to say
 * so. P13 adds the constraint when there is something to constrain.
 *
 * `status` ships as approved. §7 makes approval optional and says that
 * with the setting off "every movement goes straight in" — which is what
 * `approval_required_above` being empty means (P12.8) — so until P12.11
 * reads that setting, nothing waits for anybody. `period_locked` is the
 * same: the column is §12's, the month lock that sets it is P12.11.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('income_entries', function (Blueprint $table) {
            $table->id();

            // The day the money actually arrived — the month every figure
            // on the income side is read by (§2 principle 5).
            $table->date('collected_at');

            // Who paid, and for what. Restricted on delete rather than
            // cascaded: the ledger is not a property of the client row,
            // and the refusal is written where somebody can read it
            // (DeleteClient, DeleteService).
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();

            // §6's "البيان": what this collection was for, in words.
            $table->string('description', 255);

            // What the client paid, in the currency they paid it in.
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3);

            // The rate typed on the day, four decimals as the rates
            // table keeps them. One for the base currency, which is the
            // honest figure rather than a null meaning "no conversion".
            $table->decimal('fx_rate', 12, 4)->default(1);

            // The same amount in pounds: amount × fx_rate, stored.
            $table->decimal('amount_egp', 15, 2);

            // Where it was collected — the same list the expenses are
            // paid from (§3-5, P12.5), which is what makes §10's balance
            // per account one question and not two.
            $table->foreignId('account_id')->constrained()->restrictOnDelete();

            // The salesperson the commission is owed to (§9). See above.
            $table->foreignId('sales_employee_id')->nullable()->constrained('employees')->nullOnDelete();

            // Whether a tax invoice was issued. §6-أ's tax on revenue
            // "applies only to the movements marked tax invoice", so this
            // flag is what decides whether the rate is read at all.
            $table->boolean('is_tax_invoice')->default(false);

            // What the engine worked out and stored (§2 principle 2).
            $table->decimal('direct_cost_egp', 15, 2)->default(0);
            $table->decimal('tax_egp', 15, 2)->default(0);
            $table->decimal('net_egp', 15, 2)->default(0);

            // The receivable this collection settles (§7). No constraint
            // until P13 builds the table — see the note above.
            $table->unsignedBigInteger('receivable_id')->nullable();

            // Draft or approved (§7). Approved until P12.11 reads the
            // threshold, because with approval off nothing waits.
            $table->string('status', 20)->default('approved');

            // Where this row came from. The years before the system
            // existed arrive from Excel in P13.1, and a figure that was
            // imported is a figure the reconciliation report has to be
            // able to find again (§11).
            $table->boolean('is_imported')->default(false);
            $table->string('import_ref', 100)->nullable();

            // Whether the month this sits in has been closed (§7, P12.11).
            $table->boolean('period_locked')->default(false);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // The month, and the month read along one dimension: §10 asks
            // for the income of a period, of a client in it, of a service
            // in it, and of an account in it.
            $table->index('collected_at');
            $table->index(['client_id', 'collected_at']);
            $table->index(['service_id', 'collected_at']);
            $table->index(['account_id', 'collected_at']);
            $table->index(['sales_employee_id', 'collected_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('income_entries');
    }
};
