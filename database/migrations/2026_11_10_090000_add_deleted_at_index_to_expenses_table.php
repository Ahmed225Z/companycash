<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The one index the reads turned out to be missing (P10.2, D-070).
 *
 * Every statistic in the system reads `deleted_at is null` and every
 * query on the trash screen reads `deleted_at is not null`. The first is
 * a filter on rows the other indexes have already narrowed down, so it
 * costs nothing — but the second has nothing to narrow it down with: the
 * trash is a handful of rows, and finding them meant reading the whole
 * table, page after page, every time the screen was opened.
 *
 * Measured on 50,000 expenses with 100 of them deleted, best of five:
 *
 *   the page of deleted rows   3.89ms -> 0.14ms
 *   how many are in the trash  3.64ms -> 0.05ms
 *   how many are live          3.90ms -> 2.03ms  (covering, for paging)
 *
 * The cost of a scan grows with the table and the trash does not, so
 * this is the gap that would have widened on its own. The other three
 * indexes on the table were already carrying every read that matters —
 * see the decision for what was measured and left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropIndex(['deleted_at']);
        });
    }
};
