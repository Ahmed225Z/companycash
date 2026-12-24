<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P12.6 — what a foreign currency was worth on a day.
 *
 * §5 asks for three fields and that is all there is here: the currency,
 * the rate, the date. What it is *for* is the sentence beside them — "the
 * rate is typed into the movement by hand, with the last recorded rate
 * offered" — and that sentence is why this table is a record and not a
 * source of truth. §2's sixth principle: a movement stores the rate of
 * its own day, and the stored rate never changes afterwards. So nothing
 * reads a rate from here to compute anything; the income form reads the
 * last one to *offer* it, and the figure it computes with is the one the
 * person typed and the movement keeps.
 *
 * Which is also why the table is a row per currency per day, unique:
 * entering today's dollar twice is correcting it, not adding a second
 * dollar, and `RecordExchangeRate` writes it that way.
 *
 * The currencies themselves are not a table. The system has a list of
 * them already — the ones it has a name for, read out of the language
 * files by Settings::currencies() — and a currency is a name in two
 * languages, not a row somebody maintains (D-078).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();

            // ISO code, as Settings::currencies() lists them.
            $table->string('currency', 3);

            // Units of Egyptian pound for one unit of this currency.
            // Four decimal places and not two: this is a rate and not an
            // amount, and the rounding belongs to the amount it produces.
            $table->decimal('rate', 12, 4);

            $table->date('rate_date');

            $table->timestamps();

            // One rate per currency per day: the second entry for a day
            // is a correction of the first.
            $table->unique(['currency', 'rate_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
