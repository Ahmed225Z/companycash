<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nullable rather than defaulted on purpose: an account with
            // no role can do nothing at all (User::allows), so a row
            // created by a path that forgot to name one fails closed
            // instead of quietly arriving as an administrator. The value
            // is a string and not an enum column so a role added later is
            // a code change and not a schema migration.
            $table->string('role', 20)->nullable()->after('email');

            // An employee who leaves is switched off, not deleted: their
            // name stays on every movement they recorded (expenses.created_by
            // is null-on-delete, so removing the account would erase the
            // authorship). Signing in is refused while this is false.
            $table->boolean('is_active')->default(true)->after('role');

            $table->index('role');
        });

        // The only account in existence when this runs is the single
        // administrator the seeder creates, and it has been doing the
        // manager's job since P0.3. Spelled out rather than taken from
        // the enum: what is already stored in a column outlives the class
        // that reads it.
        DB::table('users')->whereNull('role')->update(['role' => 'manager']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn(['role', 'is_active']);
        });
    }
};
