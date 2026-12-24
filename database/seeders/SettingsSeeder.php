<?php

namespace Database\Seeders;

use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Writes every plain setting with its default value, so the settings screen
 * has rows to edit instead of an empty table.
 *
 * The dated ones are deliberately not written (P12.8). A setting with a
 * date of effect is a timeline, and a line saying "14% from the day this
 * database was built" is a decision nobody made — the default answers
 * every date until somebody records a change, which is exactly what the
 * card shows as "the default". A row here for a key nothing reads from
 * this table would be the second answer this phase exists to prevent.
 */
class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $rows = collect(array_intersect_key(Settings::DEFAULTS, Settings::plain()))
            ->map(fn (mixed $value, string $key) => [
                'key' => $key,
                'value' => json_encode($value, JSON_UNESCAPED_UNICODE),
                'group' => Settings::GROUPS[$key] ?? 'general',
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->values()
            ->all();

        DB::table('settings')->upsert($rows, ['key'], ['group', 'updated_at']);

        Settings::flush();
    }
}
