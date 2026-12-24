<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P12.8 — the two rates that were columns become dated lines.
 *
 * `services.tax_on_revenue_rate` (P12.6) and `employees.commission_rate`
 * (P12.7) both arrived with the same note written beside them: a plain
 * column until every rate in the system gets one reading by the date of
 * the movement. This is that day, so the columns go. Leaving them would
 * leave two answers to one question — the column and the timeline — and
 * whichever a later report happened to read, the other would be a lie
 * about the months behind it.
 *
 * Which is why this is a move and not a reset, the same reading as P12.5
 * and P12.4: the values already in those columns are what the company
 * believes today, so each one becomes the first line of its timeline, and
 * the *date* of that line is the honest part.
 *
 * - A commission starts the day the person started. A rate before
 *   somebody was hired is not a rate anybody earned, and P14.2 reads the
 *   months from that day forward.
 * - A service's tax starts the day the service row was written. Before
 *   that the system had no service to tax, and §6-أ's default — zero —
 *   is the truthful answer for any date earlier than the line.
 *
 * A zero tax rate writes no line at all: zero is already what §6-أ says
 * every service is until somebody sets a rate, and a line that repeats
 * the default is a row somebody would later have to interpret. Same for a
 * null commission, which is "nobody set one".
 *
 * `down()` does nothing on purpose, as in P12.4 and P12.5. Putting the
 * columns back would mean choosing which line of a timeline to flatten
 * into them, and a migration that guesses is worse than one that says it
 * cannot: the way back is the backup.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->moveServiceTaxes();
        $this->moveCommissionRates();

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('tax_on_revenue_rate');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('commission_rate');
        });
    }

    /**
     * Deliberately empty — see the note above.
     */
    public function down(): void {}

    /**
     * Each service that is actually taxed, from the day it existed.
     */
    private function moveServiceTaxes(): void
    {
        if (! Schema::hasColumn('services', 'tax_on_revenue_rate')) {
            return;
        }

        $lines = [];
        $now = now();

        foreach (DB::table('services')->get(['id', 'tax_on_revenue_rate', 'created_at']) as $service) {
            if ((float) $service->tax_on_revenue_rate === 0.0) {
                continue;
            }

            $lines[] = [
                'key' => 'tax_on_revenue_rate',
                'subject_type' => 'service',
                'subject_id' => $service->id,
                'value' => json_encode(number_format((float) $service->tax_on_revenue_rate, 2, '.', '')),
                'effective_from' => $this->day($service->created_at),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->insert($lines);
    }

    /**
     * Each salesperson's rate, from the day they started.
     */
    private function moveCommissionRates(): void
    {
        if (! Schema::hasColumn('employees', 'commission_rate')) {
            return;
        }

        $lines = [];
        $now = now();

        $employees = DB::table('employees')
            ->whereNotNull('commission_rate')
            ->get(['id', 'commission_rate', 'started_on', 'created_at']);

        foreach ($employees as $employee) {
            $lines[] = [
                'key' => 'commission_rate',
                'subject_type' => 'employee',
                'subject_id' => $employee->id,
                'value' => json_encode(number_format((float) $employee->commission_rate, 2, '.', '')),
                'effective_from' => $this->day($employee->started_on ?? $employee->created_at),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->insert($lines);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function insert(array $lines): void
    {
        if ($lines !== []) {
            DB::table('settings_history')->insert($lines);
        }
    }

    private function day(mixed $value): string
    {
        return $value === null
            ? now()->toDateString()
            : Carbon::parse($value)->toDateString();
    }
};
