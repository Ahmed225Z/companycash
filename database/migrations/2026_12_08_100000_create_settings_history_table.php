<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P12.8 — when a rate started being the rate.
 *
 * §2's seventh principle is the reason this table exists: every rate and
 * every rule is edited from the settings rather than written in the code,
 * "and has a date of effect so the old calculations do not change". The
 * `settings` table cannot carry that — it holds one row per key, which is
 * one answer, today's — and a system whose only answer is today's answers
 * March with December's figure. §15-4 is that sentence as a test: the VAT
 * goes from 14% to 15% from the first of next month, the movements
 * already recorded do not move, and the new ones use the new rate.
 *
 * §12 names the columns `key, value, effective_from` and this table has
 * them. What it adds is the pair that says *whose* rate a line is about.
 * Two of the figures §6-أ asks for do not belong to the company as a
 * whole: the tax on revenue belongs to a service, and the commission
 * belongs to a salesperson. Those two arrived as plain columns in P12.6
 * and P12.7 with a note each saying so, because dating one column alone
 * would have been a second mechanism for the same question — and here the
 * question gets its one answer. A rate kept in two places with two
 * readings is the bug this phase exists to prevent.
 *
 * So `subject_type` and `subject_id` are the owner of a line, by the
 * morph names the trail already uses ('service', 'employee'). They are
 * not nullable: a company-wide setting stores the empty string and zero,
 * because in MySQL two NULLs are never equal and the unique index below
 * — which is what makes a second entry for the same day a *correction*
 * rather than a second truth — would not see duplicates at all. The same
 * reading as the exchange rates and the employee transfers: one line per
 * subject per day.
 *
 * The value is JSON, as `settings.value` is, so a figure comes back the
 * shape it went in — a rate as a string of two decimals for bcmath to
 * read (P12.9), a threshold as an integer, "no ceiling" as null. A stored
 * null is deliberately not the same as no line at all: a commission
 * cleared from today is somebody who no longer has a rate, and the
 * default must not quietly answer in its place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings_history', function (Blueprint $table) {
            $table->id();

            // The setting, by the same name the code asks for it by:
            // a key of App\Support\Settings::DEFAULTS for a company-wide
            // one, or a column name ('tax_on_revenue_rate') for a rate
            // that belongs to a row.
            $table->string('key', 100);

            // Whose rate this is. The empty string and zero are "the
            // company's" — see the note above on why not null.
            $table->string('subject_type', 50)->default('');
            $table->unsignedBigInteger('subject_id')->default(0);

            // JSON, like the settings table: null is a value somebody
            // stored and not an absence.
            $table->text('value')->nullable();

            // The day this value starts being the answer. A read asks for
            // the last line on or before the date of the movement.
            $table->date('effective_from');

            $table->timestamps();

            // One line per setting per subject per day: entering today's
            // rate twice corrects it rather than recording two rates.
            $table->unique(
                ['key', 'subject_type', 'subject_id', 'effective_from'],
                'settings_history_line_unique',
            );

            // How every read arrives: this key, this owner, newest line
            // on or before a date.
            $table->index(['subject_type', 'subject_id', 'key', 'effective_from'], 'settings_history_read_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings_history');
    }
};
