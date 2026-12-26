<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * P12.15 — a session ends after two idle hours (§13), so nobody is
 * remembered any more. The cookies handed out before today would still
 * sign their browsers back in; without the token behind them they do not.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->update(['remember_token' => null]);
    }

    public function down(): void
    {
        // Nothing to give back: people sign in again.
    }
};
