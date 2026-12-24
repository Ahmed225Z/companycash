<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P12.2 — the trail keeps both values and says why.
 *
 * The table was already recording who changed what, in one column that
 * held the pairs: ['amount' => ['from' => x, 'to' => y]]. The SRS asks
 * for the two values as two columns (§12, audit_logs) and for a reason
 * beside them (§3-1), so the pairs are split into old_values and
 * new_values and `changes` goes away.
 *
 * The lines already written are split rather than dropped: a trail that
 * starts over on the day it is widened is not a trail. The split is
 * exact in both directions — the pair is the two columns read together —
 * so down() puts the old column back with nothing lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            // Field => value, as the row stood before and after. Both
            // carry the same keys: what moved, and nothing else.
            $table->json('old_values')->nullable()->after('subject_id');
            $table->json('new_values')->nullable()->after('old_values');

            // Why, in the reader's own words. Asked for when the system
            // demands one — an edit to a month that was closed — and null
            // everywhere else, which is most of the trail.
            $table->string('reason', 500)->nullable()->after('new_values');
        });

        $this->split();

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropColumn('changes');
        });
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->json('changes')->nullable()->after('subject_id');
        });

        $this->join();

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropColumn(['old_values', 'new_values', 'reason']);
        });
    }

    /**
     * One column of pairs into two columns of values.
     */
    private function split(): void
    {
        $this->each(function (object $row) {
            $pairs = json_decode((string) $row->changes, true);

            if (! is_array($pairs) || $pairs === []) {
                return null;
            }

            $old = [];
            $new = [];

            foreach ($pairs as $field => $pair) {
                $old[$field] = is_array($pair) ? ($pair['from'] ?? null) : null;
                $new[$field] = is_array($pair) ? ($pair['to'] ?? null) : $pair;
            }

            return [
                'old_values' => $this->encode($old),
                'new_values' => $this->encode($new),
            ];
        });
    }

    /**
     * And back: the two columns read together are the pair again.
     */
    private function join(): void
    {
        $this->each(function (object $row) {
            $old = json_decode((string) $row->old_values, true) ?: [];
            $new = json_decode((string) $row->new_values, true) ?: [];

            if (! is_array($old) || ! is_array($new)) {
                return null;
            }

            $pairs = [];

            foreach (array_keys($old + $new) as $field) {
                $pairs[$field] = [
                    'from' => $old[$field] ?? null,
                    'to' => $new[$field] ?? null,
                ];
            }

            return $pairs === [] ? null : ['changes' => $this->encode($pairs)];
        });
    }

    /**
     * Walk the whole trail in batches, updating what the callback returns.
     *
     * By id and in chunks: this table is the one that grows for ever, and
     * a migration that loads all of it is a migration that stops working
     * on the installation that needed it most.
     *
     * @param  callable(object): ?array<string, string>  $change
     */
    private function each(callable $change): void
    {
        DB::table('activity_logs')->orderBy('id')->chunkById(500, function ($rows) use ($change) {
            foreach ($rows as $row) {
                $values = $change($row);

                if ($values !== null) {
                    DB::table('activity_logs')->where('id', $row->id)->update($values);
                }
            }
        });
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function encode(array $values): string
    {
        return (string) json_encode($values, JSON_UNESCAPED_UNICODE);
    }
};
