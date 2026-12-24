<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P12.5 — every expense comes out of an account, and the payment method
 * column goes away.
 *
 * A data migration and not a column swap. The method each expense carried
 * is the best evidence there will ever be of where its money came from, so
 * each of the five words becomes the row that means the same thing and
 * nothing is re-filed by judgement: cash out of the safe, a transfer out
 * of the bank, a card payment on the card, a wallet payment on the
 * wallet. An expense that named no method at all goes to the default
 * account, which is the safe (see the migration before this one).
 *
 * The column is NOT NULL when this finishes, and that is the acceptance
 * criterion written into the schema rather than hoped for — the same
 * reading P12.3 took for the department. A balance per account is a sum
 * over the movements that name it, and an expense naming none is money
 * that left the company from nowhere.
 *
 * `down()` does nothing, and says so. The mapping forward is exact but it
 * is not reversible in general: an account the manager adds tomorrow was
 * never a payment method, and the five words cannot be recovered from a
 * list that has grown. The way back from here is the backup, which is why
 * the accounts table joined it in this same phase (Shape::TABLES).
 */
return new class extends Migration
{
    /**
     * The payment method as it was stored => the account slug it becomes.
     *
     * Frozen here on purpose, the same way P12.3 and P12.4 froze theirs:
     * this is the list as it stands the day the migration is written, and
     * a migration that read it out of the code would be a migration that
     * stops meaning what it meant the week somebody edits the code.
     *
     * `other` is on the list and maps to nothing — the system no longer
     * has a place called "somewhere else", so those expenses are treated
     * like the ones that named no method at all.
     *
     * @var array<string, ?string>
     */
    private const METHODS = [
        'cash' => 'cash',
        'bank' => 'bank',
        'card' => 'card',
        'wallet' => 'wallet',
        'other' => null,
    ];

    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            // Nullable for as long as it takes to fill it in, like the
            // department before it.
            $table->foreignId('account_id')
                ->nullable()
                ->after('department_id')
                ->constrained('accounts')
                ->restrictOnDelete();

            // The reading the balance report is built on: one account
            // over one period. Same shape as the two indexes beside it.
            $table->index(['account_id', 'spent_at']);
        });

        $this->file();

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('account_id')->nullable(false)->change();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn('payment_method');
        });
    }

    public function down(): void
    {
        /*
         * Deliberately empty. See the note at the top: the way back from
         * this migration is a backup taken before it, not a reverse
         * mapping that would have to invent payment methods for accounts
         * that never were any.
         */
    }

    /**
     * Give every expense the account its payment method named.
     *
     * One statement per method rather than a row at a time: this is the
     * table that grows, and all four are a single equality.
     */
    private function file(): void
    {
        $accounts = DB::table('accounts')->pluck('id', 'slug');

        $default = DB::table('accounts')->where('is_default', true)->value('id')
            ?? DB::table('accounts')->orderBy('id')->value('id');

        if ($default === null) {
            return;
        }

        foreach (self::METHODS as $method => $slug) {
            $id = $slug === null ? null : $accounts->get($slug);

            if ($id === null) {
                continue;
            }

            DB::table('expenses')
                ->where('payment_method', $method)
                ->whereNull('account_id')
                ->update(['account_id' => $id]);
        }

        // Whatever is left: no method, an empty string, or `other`.
        DB::table('expenses')->whereNull('account_id')->update(['account_id' => $default]);
    }
};
