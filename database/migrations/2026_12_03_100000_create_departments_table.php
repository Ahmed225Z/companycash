<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P12.3 — the teams the money is read by.
 *
 * A table and not an enum, which is the SRS's own word (§3-2) and the
 * only shape the phases after this one can use: P12.7 hangs an employee's
 * history off a department with a from_date, P14.4 reads a profit per
 * department, and the assets in P13 are bought for one. A list in code
 * cannot be pointed at by a row.
 *
 * The nine rows are written out here rather than left to a seeder. The
 * column added in the next migration points at them, and a seeder is
 * something an installation may or may not have run — what a column
 * already holds has to outlive the code that wrote it, which is the
 * reading the role migration took. A tenth department after today is a
 * row somebody adds, not a migration somebody writes.
 */
return new class extends Migration
{
    /**
     * The nine the specification names, in the order they are read in.
     *
     * @var list<array{string, string, string}>
     */
    private const CATALOGUE = [
        ['programming', 'برمجة', 'Programming'],
        ['social-media', 'سوشيال ميديا', 'Social media'],
        ['google-ads', 'إعلانات جوجل', 'Google Ads'],
        ['hosting', 'استضافة', 'Hosting'],
        ['branding', 'هوية', 'Branding'],
        ['photography', 'تصوير', 'Photography'],
        ['sales-marketing', 'سيلز وتسويق', 'Sales & marketing'],
        ['administration', 'إدارة', 'Administration'],
        ['shared', 'مشترك', 'Shared'],
    ];

    /**
     * Which of them is the one that belongs to everybody.
     */
    private const SHARED = 'shared';

    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();

            // The name the code knows a department by — the migration
            // after this one files expenses against these, and so does
            // every later phase that has to name one.
            $table->string('slug', 50)->unique();

            $table->string('name_ar', 100);
            $table->string('name_en', 100);

            // The department that carries what cannot be filed under one
            // team: the rent, the electricity, the internet line. Marked
            // rather than recognised by its slug, because P14.4 divides
            // this one across the others and has to find it by what it
            // is — a company that renames it has not changed what it is.
            $table->boolean('is_shared')->default(false);

            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();
        });

        $now = now();

        DB::table('departments')->insert(array_map(fn (array $row, int $order): array => [
            'slug' => $row[0],
            'name_ar' => $row[1],
            'name_en' => $row[2],
            'is_shared' => $row[0] === self::SHARED,
            'sort_order' => $order,
            'created_at' => $now,
            'updated_at' => $now,
        ], self::CATALOGUE, array_keys(self::CATALOGUE)));
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};
