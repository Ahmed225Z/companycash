<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P12.9 — a cost that belongs to one client, inside the movement it
 * belongs to.
 *
 * §2's first principle is the whole reason this table exists rather than
 * a few more rows in `expenses`: the governing question is "does this
 * cost belong to a particular client?", and when the answer is yes the
 * cost is recorded inside the income movement and never in the company's
 * own spending (principle 3). A line here is therefore not a small
 * expense — it is part of how one collection's net is worked out, and it
 * is deducted once, here, and shown in the expense reports under "client
 * costs — for reading only" (P12.12).
 *
 * `cost_egp` and `multiplier_applied` are the two columns that make the
 * arithmetic auditable. §6-أ's equation for advertising is the spend
 * times one plus the value added tax times one plus the extra discount,
 * and the factor those two rates produce is stored on the line rather
 * than inferred from it. That is what lets somebody open a line from
 * March 2026 and see that it was multiplied by 1.1742 — and that the
 * 1.1900 on this year's lines is a rate that moved, not a figure that
 * broke.
 *
 * `account_id` is required, and §6 is why: "the direct cost line is
 * deducted from the balance of the account it was paid from, so the safe
 * and the bank stay right, but it never touches the company's expenses".
 * A line with no account would be money that left no account, which is
 * the one thing §10's balance per account cannot survive.
 *
 * The lines cascade with their movement and the movement alone: they
 * describe one collection's net and mean nothing without it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('income_direct_costs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('income_entry_id')->constrained()->cascadeOnDelete();

            // Which of §5's closed list of kinds this is. Restricted, so
            // a kind with lines behind it is switched off and not deleted
            // (DeleteCostType) — the cost-by-type report in §10 reads it.
            $table->foreignId('cost_type_id')->constrained('direct_cost_types')->restrictOnDelete();

            // What was paid, in the currency it was paid in, and the rate
            // of that day — the same three columns as the movement's own,
            // because ad spend is billed in dollars and the net is read in
            // pounds (§6-أ's last line).
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3);
            $table->decimal('fx_rate', 12, 4)->default(1);
            $table->decimal('amount_egp', 15, 2);

            // The factor §6-أ's equation produced on the day, and the cost
            // it produced. Four decimals: 1.14 × 1.03 is 1.1742, and a
            // factor rounded to two would be a cost out by piastres on
            // every line in the year.
            $table->decimal('multiplier_applied', 8, 4)->default(1);
            $table->decimal('cost_egp', 15, 2);

            // Which account it went out of (§6). Restricted like the
            // movement's own, and like an expense's.
            $table->foreignId('account_id')->constrained()->restrictOnDelete();

            // Who was paid, where anybody was: the ad platform, the
            // freelancer, the printer.
            $table->string('vendor', 150)->nullable();

            $table->string('note', 255)->nullable();

            $table->timestamps();

            // The two readings: a movement's own lines, and §10's "client
            // costs grouped by type".
            $table->index('income_entry_id');
            $table->index('cost_type_id');
            $table->index('account_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('income_direct_costs');
    }
};
