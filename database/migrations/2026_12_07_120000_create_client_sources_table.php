<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P12.6 — where a client came from.
 *
 * The first of the base data tables (§5), and the smallest: eight rows
 * answering one question on the client form. It exists for a report that
 * is not built yet — §10's "source channels", which divides what the
 * company spent on marketing by the clients each channel brought in — and
 * that report is the reason this is a table and not free text. "Facebook",
 * "facebook" and "فيسبوك" typed by three people are three channels in any
 * sum, and a cost per client computed over them is three wrong answers.
 *
 * The eight rows arrive with the schema, like the departments and the
 * accounts before them: the clients table in this same phase points at
 * them, and what a column already holds has to outlive the code that
 * wrote it. A ninth channel after today is a row somebody adds.
 */
return new class extends Migration
{
    /**
     * The eight §5 names, in the order they are offered in.
     *
     * @var list<array{string, string, string}>
     */
    private const CATALOGUE = [
        ['facebook', 'فيسبوك', 'Facebook'],
        ['google', 'جوجل', 'Google'],
        ['linkedin', 'لينكدإن', 'LinkedIn'],
        ['yellow-pages', 'يلو بيدجز', 'Yellow Pages'],
        ['referral', 'ترشيح عميل', 'Client referral'],
        ['network', 'معارف', 'Personal network'],
        ['website', 'موقع الشركة', 'Company website'],
        ['other', 'أخرى', 'Other'],
    ];

    public function up(): void
    {
        Schema::create('client_sources', function (Blueprint $table) {
            $table->id();

            // What the code knows a channel by. The seeded clients of
            // P13 and the channel report both name these.
            $table->string('slug', 50)->unique();

            $table->string('name_ar', 100);
            $table->string('name_en', 100);

            // A channel the company stopped using stops being offered
            // without taking its clients' history with it — the same
            // reading as a switched-off account.
            $table->boolean('is_active')->default(true);

            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();
        });

        $now = now();

        DB::table('client_sources')->insert(array_map(fn (array $row, int $order): array => [
            'slug' => $row[0],
            'name_ar' => $row[1],
            'name_en' => $row[2],
            'is_active' => true,
            'sort_order' => $order,
            'created_at' => $now,
            'updated_at' => $now,
        ], self::CATALOGUE, array_keys(self::CATALOGUE)));
    }

    public function down(): void
    {
        Schema::dropIfExists('client_sources');
    }
};
