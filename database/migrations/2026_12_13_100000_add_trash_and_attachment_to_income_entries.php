<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P12.10 — the two columns the recording screen needs.
 *
 * `deleted_at`, because the user decided that a collection deleted by
 * mistake goes to the trash exactly like an expense does (asked in so many
 * words, 2026-12-13): a soft delete is already invisible to every query
 * behind every total, so the figures drop the moment it is deleted and
 * come back the moment it is restored, and the manager alone ends it for
 * good. The cost lines need no column of their own — they mean nothing
 * without their movement, they are only ever read through it, and they
 * leave with it when it is erased (the foreign key cascades).
 *
 * `attachment_path`, because §6 asks for the invoice or the transfer
 * receipt beside the movement. Kept on the private disk under its own
 * directory and served from a route behind the login, the reading D-022
 * gave the expenses' receipts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('income_entries', function (Blueprint $table) {
            $table->string('attachment_path')->nullable()->after('import_ref');
            $table->softDeletes();

            // The trash reads deleted rows newest first, and every other
            // query reads the ones that are not: the same index P10.2
            // found missing on the expenses.
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('income_entries', function (Blueprint $table) {
            $table->dropIndex(['deleted_at']);
            $table->dropSoftDeletes();
            $table->dropColumn('attachment_path');
        });
    }
};
