<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P12.11 — the months that have been reviewed and closed (§4).
 *
 * A row is a closed month, and a month with no row is open. The expenses
 * and the income are closed together, because what is being protected is
 * "the figures of the months that were reviewed" and a month's profit is
 * read from both — so the fact is kept once, here, and not as a flag on
 * every movement of two ledgers. The `period_locked` column §12 asks for
 * on a collection is written from this table and never read instead of it.
 *
 * Opening a month deletes its row. Who closed it, who opened it and why
 * is the trail's to remember, and it does (§3-1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('period_locks', function (Blueprint $table) {
            $table->id();

            // The first day of the month. Unique: a month is closed once.
            $table->date('month')->unique();

            // Closing outlives the account that did it.
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('period_locks');
    }
};
