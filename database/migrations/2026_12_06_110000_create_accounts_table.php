<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P12.5 — the places the company's money actually sits.
 *
 * Until now an expense carried a payment method: a word describing how it
 * was paid, out of a closed list in the code. The specification replaces
 * that with accounts (§3-5) — the safe, a row per bank account, the
 * wallet, InstaPay — for one reason: a method cannot hold a balance. "How
 * much is in the safe?" is the question §10 asks, and a label on an
 * expense can never answer it, while a row something points at can.
 *
 * A table and not an enum, and the same reading as the departments before
 * it: income names one of these too (§6), the direct cost lines of an
 * income movement come out of one, and the capital movements in P13 go
 * into one. One list, pointed at from everywhere, is what makes the
 * balance per account a single sum rather than four.
 *
 * The rows are written out here rather than left to a seeder, exactly as
 * the departments were: the migration after this one files every existing
 * expense against them, and what a column already holds has to outlive
 * the code that wrote it.
 *
 * Five rows and not the four the specification lists, and that is the
 * company's own data talking. The system has been recording a card
 * separately from a bank transfer since P1, and 462 of the expenses on
 * hand say "card" — so the card keeps its row rather than being filed
 * under the bank by a guess nobody asked for. Its *type* is bank, because
 * that is where the money is. What the person recording an expense wants
 * is the list they already know, with somewhere for every row to go
 * (D-077).
 */
return new class extends Migration
{
    /**
     * slug, name in Arabic, name in English, type.
     *
     * The slugs of the first four are the words the payment method column
     * stored, which is not a coincidence: the migration beside this one
     * files `cash` under `cash`, and so does a spreadsheet exported
     * before today when it is imported back (see Account::LEGACY_METHODS).
     *
     * @var list<array{string, string, string, string}>
     */
    private const CATALOGUE = [
        ['cash', 'خزنة', 'Cash box', 'cash'],
        ['bank', 'حساب بنكي', 'Bank account', 'bank'],
        ['card', 'بطاقة', 'Card', 'bank'],
        ['wallet', 'فودافون كاش', 'Vodafone Cash', 'wallet'],
        ['instapay', 'إنستاباي', 'InstaPay', 'instapay'],
    ];

    /**
     * Where money goes out of when nobody says where.
     *
     * The safe, and not a fifth "unspecified" account: an account the
     * balance report cannot locate is worse than useless, and cash out of
     * the drawer is what an expense nobody wrote a method on actually
     * was. Marked with a flag rather than recognised by this slug, so a
     * company that renames it, or decides the bank is the honest default,
     * has not broken the rule — see Account::default().
     */
    private const DEFAULT = 'cash';

    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();

            // What the code knows an account by. The migration after this
            // one files expenses by these, and so does the importer.
            $table->string('slug', 50)->unique();

            $table->string('name_ar', 100);
            $table->string('name_en', 100);

            // Which kind of place this is: a safe, a bank account, a
            // wallet, InstaPay. The four the specification names — the
            // kinds are closed, the rows are not.
            $table->string('type', 20);

            // The one that answers for an expense that names no account.
            $table->boolean('is_default')->default(false);

            // A bank account that was closed stops being offered without
            // taking its history with it: the expenses paid out of it are
            // still the company's spending, and a row somebody deleted to
            // tidy up is a hole in every balance after it.
            $table->boolean('is_active')->default(true);

            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();
        });

        $now = now();

        DB::table('accounts')->insert(array_map(fn (array $row, int $order): array => [
            'slug' => $row[0],
            'name_ar' => $row[1],
            'name_en' => $row[2],
            'type' => $row[3],
            'is_default' => $row[0] === self::DEFAULT,
            'is_active' => true,
            'sort_order' => $order,
            'created_at' => $now,
            'updated_at' => $now,
        ], self::CATALOGUE, array_keys(self::CATALOGUE)));
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
