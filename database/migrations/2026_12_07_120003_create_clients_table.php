<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P12.6 — who the money comes from.
 *
 * The fields are §5's, one for one: the name, the company, the mobile,
 * the email, the country, the currency they usually pay in, the
 * salesperson responsible, where they came from, the date of the first
 * deal, and the state. Every income movement names one of these rows
 * (§6), the receivables in P13 hang off one, and §10's client report —
 * "the top ten clients, each one's share of the income, and a warning
 * when one of them is over 25%" — is read along this table.
 *
 * Two columns are worth the words:
 *
 * `phone` is unique, which is §5's own instruction ("prevent duplicates
 * by mobile/name"). The database enforces the mobile because a mobile is
 * a fact with one spelling once the punctuation is taken out of it, and
 * that is what CreateClient writes here. The name is the other half of
 * that sentence and is *not* a unique index: "عميل أ" and "شركة أ" are
 * the example §5 gives of the same client entered twice, and no index can
 * see that. The action looks for it and refuses, which is a sentence
 * somebody can read and act on rather than an SQL error.
 *
 * `sales_user_id` points at the account that signs in, not at an employee
 * row — the employees arrive in P12.7. The matrix is the reason: §4 lets
 * a salesperson "add a client and edit their own clients", and "their
 * own" is a question asked about whoever is reading the screen. P12.7
 * ties an employee to their account, and the commission report in P14.2
 * reaches the employee through this column rather than instead of it
 * (D-078).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();

            $table->string('name', 150);

            // The company this person is from. Not required: half the
            // company's client list is a person with a phone number.
            $table->string('company', 150)->nullable();

            // Digits only, as CreateClient normalises it. Unique, and
            // nullable because a client without a phone is a client.
            $table->string('phone', 30)->nullable()->unique();

            $table->string('email', 150)->nullable();
            $table->string('country', 60)->nullable();

            // What they usually pay in. A suggestion the income form
            // starts from, not a rule — a movement carries its own
            // currency and its own rate (§2 principle 6).
            $table->string('default_currency', 3)->nullable();

            // The salesperson responsible. Nulled rather than restricted
            // when an account is removed: a client is still a client
            // after whoever sold to them has gone.
            $table->foreignId('sales_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->foreignId('source_id')->nullable()->constrained('client_sources')->nullOnDelete();

            // When this client first paid for anything. Typed in rather
            // than derived, because the years before the system existed
            // are imported in P13 and the first deal may predate them.
            $table->date('first_deal_at')->nullable();

            // Working with us, or stopped. §10 counts both — "new and
            // stopped clients" is one of its figures.
            $table->string('status', 20)->default('active');

            $table->timestamps();

            // The two the screens read by: the salesperson's own list,
            // and the list narrowed to one state.
            $table->index('sales_user_id');
            $table->index('status');
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
