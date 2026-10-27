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
     * Who deleted each of these, by the name they sign in under.
     *
     * One query for a whole page of rows, and the last word wins: a row
     * deleted, restored and deleted again is named by whoever deleted it
     * the second time. Read from the trail rather than from a column on
     * the row, because there is no such column — the tables record when
     * something was deleted, never by whom, and this is the only place
     * that remembers.
     *
     * A name can still come back null: the account may have been removed
     * since, which nulls user_id, and a branch deleted before this trail
     * existed left no line at all.
     *
     * @param  list<int>  $ids
     * @return array<int, string|null>
     */
    public function deletedBy(string $subjectType, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('activity_logs')
            ->leftJoin('users', 'users.id', '=', 'activity_logs.user_id')
            ->where('activity_logs.action', 'deleted')
            ->where('activity_logs.subject_type', $subjectType)
            ->whereIn('activity_logs.subject_id', $ids)
            ->orderByDesc('activity_logs.id')
            ->get(['activity_logs.subject_id as subject_id', 'users.name as name']);

        $names = [];

        foreach ($rows as $row) {
            $id = (int) $row->subject_id;

            // Ordered newest first, so the first line seen for a subject
            // is its latest one. A null name is still an answer and must
            // not be written over by an older line.
            if (! array_key_exists($id, $names)) {
                $names[$id] = $row->name;
            }
        }

        return $names;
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
