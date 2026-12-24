<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P12.6 — what the company sells.
 *
 * The six §5 names: Development, SMM, SEM, Hosting, Identity, Media
 * Production. One income movement is one service (§6) — a client who paid
 * for two is two movements — so this is the column every figure on the
 * income side is read along, exactly as the category is on the spending
 * side.
 *
 * Each service names a department, and that is not a duplicate of the
 * list in P12.3: a department is a team the money is read by, and a
 * service is a thing sold. They happen to line up one to one today, which
 * is why the six rows below point at the six teams that do the work —
 * and the day the company sells something two teams deliver, the service
 * is a new row and the department it is filed under is a decision, not a
 * rename.
 *
 * `tax_on_revenue_rate` is the figure §6-أ calls "tax on revenue — per
 * the setting, zero by default". It sits on the row because the rate is a
 * property of the service and not of the company: §12 puts it here. What
 * it does not have yet is a date of effect — P12.8 adds that to every
 * rate in the system at once (`settings_history`), and a rate stored in
 * two places with two readings is the bug that phase exists to prevent.
 */
return new class extends Migration
{
    /**
     * code, name in Arabic, name in English, the department's slug.
     *
     * @var list<array{string, string, string, string}>
     */
    private const CATALOGUE = [
        ['development', 'تطوير وبرمجة', 'Development', 'programming'],
        ['smm', 'سوشيال ميديا', 'SMM', 'social-media'],
        ['sem', 'إعلانات جوجل', 'SEM', 'google-ads'],
        ['hosting', 'استضافة', 'Hosting', 'hosting'],
        ['identity', 'هوية', 'Identity', 'branding'],
        ['media-production', 'إنتاج ميديا', 'Media Production', 'photography'],
    ];

    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();

            // What the code and the import templates know a service by
            // (§11: the `service` column of the income template).
            $table->string('code', 50)->unique();

            $table->string('name_ar', 100);
            $table->string('name_en', 100);

            // The team that delivers it. Restricted rather than nulled on
            // delete: a service whose department went would be income
            // nobody can read a departmental profit from (§10).
            $table->foreignId('department_id')->constrained()->restrictOnDelete();

            // Tax on revenue, as a percentage of the collected amount.
            // Zero by default, which is what §6-أ says every service is
            // until somebody sets it.
            $table->decimal('tax_on_revenue_rate', 5, 2)->default(0);

            // A service the company stopped offering stops being offered
            // on the form and keeps every movement already filed under it.
            $table->boolean('is_active')->default(true);

            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();
        });

        $departments = DB::table('departments')->pluck('id', 'slug');
        $now = now();

        DB::table('services')->insert(array_map(fn (array $row, int $order): array => [
            'code' => $row[0],
            'name_ar' => $row[1],
            'name_en' => $row[2],
            'department_id' => $departments[$row[3]],
            'tax_on_revenue_rate' => 0,
            'is_active' => true,
            'sort_order' => $order,
            'created_at' => $now,
            'updated_at' => $now,
        ], self::CATALOGUE, array_keys(self::CATALOGUE)));
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
