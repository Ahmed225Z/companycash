<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;

/**
 * Writes the trail of who changed what.
 *
 * Every action in the domain records one line here. The subject is stored
 * through the morph map, so the log stays readable — "expense_category",
 * not a namespace that changes when the code is reorganised.
 */
class ActivityLogger
{
    public function record(string $action, ?Model $subject = null, array $changes = []): void
    {
        DB::table('activity_logs')->insert([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'changes' => $changes === [] ? null : json_encode($changes, JSON_UNESCAPED_UNICODE),
            'ip' => Request::ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * What a save is about to alter, as field => from/to.
     *
     * Read before save(), while the model still remembers what it looked
     * like: once Eloquent has written the row it treats the new values as
     * the original ones. Only the fields that moved are recorded — a log
     * that repeats every column on every edit is a log nobody reads.
     *
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public function pendingChanges(Model $model): array
    {
        $changes = [];

        foreach (array_keys($model->getDirty()) as $field) {
            if (in_array($field, ['updated_at', 'updated_by'], true)) {
                continue;
            }

            $changes[$field] = [
                'from' => $model->getOriginal($field),
                'to' => $model->getAttribute($field),
            ];
        }

        return $changes;
    }
}
