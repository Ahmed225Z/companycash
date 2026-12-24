<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P12.9 — the rule that turns a direct cost into a cost.
 *
 * §6-أ is a table with one row per service, and its third column is the
 * only part of it the code cannot work out for itself: "the cost
 * equation". For SMM and SEM it is the spend times one plus the value
 * added tax times one plus the extra discount; for everything else it is
 * the amount as it is. P12.6 built `services` deliberately without this
 * column and wrote the reason beside it — the rule arrives with the
 * engine that reads it, because a column nothing reads is a column
 * nobody can tell is wrong.
 *
 * It is a column on the row and not a `match` in the engine, which is
 * what the phase was asked for in so many words: the engine does not
 * read the rule from the code, it reads it from the row. §6-أ's own
 * sentence is why — the rules are "default and edited from the settings",
 * so the day the company starts charging the multipliers on a service it
 * does not charge them on today, that is a select on the services card
 * and not a deployment.
 *
 * The two multipliers themselves are not here. They are company-wide
 * rates with a date of effect (`vat_on_ad_spend_percent` and
 * `extra_discount_percent`, P12.8), so what this column says is *whether*
 * they apply — never what they are. A movement in March multiplied by
 * March's figures stays multiplied by March's figures however often they
 * move afterwards, which is §15-4 read on the cost side.
 *
 * Two values and not a list of services: `as_is` and `ad_spend`. The
 * second is named after what is being charged rather than after the two
 * services that charge it, because the rule is the thing — a seventh
 * service selling advertising would name this rule, not SMM.
 */
return new class extends Migration
{
    /** The rule as it ships: the amount as it is (§6-أ's default). */
    private const AS_IS = 'as_is';

    /** The spend, with the two multipliers on it. */
    private const AD_SPEND = 'ad_spend';

    /** The services §6-أ gives that rule to. */
    private const ADVERTISING = ['smm', 'sem'];

    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->string('net_rule', 20)->default(self::AS_IS)->after('department_id');
        });

        DB::table('services')
            ->whereIn('code', self::ADVERTISING)
            ->update(['net_rule' => self::AD_SPEND]);
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('net_rule');
        });
    }
};
