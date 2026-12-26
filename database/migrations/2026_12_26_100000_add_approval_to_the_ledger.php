<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's answers of 2026-12-26 (D-085): the third role is the office
 * manager and not an accountant, and approval covers the expenses too.
 *
 * Every expense already here was in the figures the day it was recorded,
 * so it arrives approved. Who approved the older movements is left empty
 * rather than guessed; the trail still has the line for each.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('role', 'accountant')->update(['role' => 'office_manager']);

        Schema::table('expenses', function (Blueprint $table) {
            $table->string('status', 20)->default('approved')->after('system_source');

            // With the date, because every figure asks for the two of them
            // together. On its own the status would match nearly every
            // row and could still be picked over the date's index.
            $table->index(['status', 'spent_at']);
        });

        foreach (['expenses', 'income_entries'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('approved_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            });
        }
    }

    public function down(): void
    {
        foreach (['expenses', 'income_entries'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('approved_by');
                $table->dropColumn('approved_at');
            });
        }

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropIndex(['status', 'spent_at']);
            $table->dropColumn('status');
        });

        DB::table('users')->where('role', 'office_manager')->update(['role' => 'accountant']);
    }
};
