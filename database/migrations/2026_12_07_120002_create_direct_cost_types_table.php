<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P12.6 — the kinds of cost that belong to a client rather than to the
 * company.
 *
 * The seven §5 names: ad spend, a domain, a server for a client, an
 * outside photographer, a freelancer, printing for a client, and other.
 * The first principle of §2 is the question these answer — "does this
 * cost belong to one client?" If yes it is a line inside the income
 * movement and never an expense of the company's (§2 principle 3), and
 * this table is the closed list of what such a line can be.
 *
 * Each type names the services it belongs to, which is §5's own sentence
 * ("every type is tied to particular services"): the form recording an
 * SMM movement offers ad spend and not printing. The link is a pivot and
 * not a column because a freelancer is a cost on development and on
 * identity both — one type, two services.
 *
 * A type with no service at all is offered everywhere, and "other" ships
 * that way on purpose: it is the row that means "something nobody listed",
 * and a list of services on it would be a list of the places something
 * unlisted is allowed to happen.
 */
return new class extends Migration
{
    /**
     * slug, name in Arabic, name in English, the service codes it
     * belongs to — empty meaning every service.
     *
     * @var list<array{string, string, string, list<string>}>
     */
    private const CATALOGUE = [
        ['ad-spend', 'إنفاق إعلانات', 'Ad spend', ['smm', 'sem']],
        ['domain', 'دومين', 'Domain', ['hosting']],
        ['client-hosting', 'سيرفر أو استضافة للعميل', 'Client server or hosting', ['hosting']],
        ['external-photography', 'تصوير خارجي', 'External photography', ['media-production']],
        ['freelancer', 'فريلانسر أو أوتسورس', 'Freelancer or outsourcing', ['development', 'identity']],
        ['client-printing', 'طباعة للعميل', 'Client printing', ['identity']],
        ['other', 'أخرى', 'Other', []],
    ];

    public function up(): void
    {
        Schema::create('direct_cost_types', function (Blueprint $table) {
            $table->id();

            // What the code and the import templates know a type by
            // (§11: the `direct_cost_type` column).
            $table->string('slug', 50)->unique();

            $table->string('name_ar', 100);
            $table->string('name_en', 100);

            $table->boolean('is_active')->default(true);

            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();
        });

        Schema::create('direct_cost_type_service', function (Blueprint $table) {
            $table->id();

            $table->foreignId('direct_cost_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();

            $table->unique(['direct_cost_type_id', 'service_id']);
        });

        $services = DB::table('services')->pluck('id', 'code');
        $now = now();

        foreach (self::CATALOGUE as $order => [$slug, $nameAr, $nameEn, $codes]) {
            $id = DB::table('direct_cost_types')->insertGetId([
                'slug' => $slug,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'is_active' => true,
                'sort_order' => $order,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($codes as $code) {
                DB::table('direct_cost_type_service')->insert([
                    'direct_cost_type_id' => $id,
                    'service_id' => $services[$code],
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('direct_cost_type_service');
        Schema::dropIfExists('direct_cost_types');
    }
};
