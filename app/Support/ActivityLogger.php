<?php

namespace App\Support;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;

/**
 * Writes the trail of who changed what, from which value to which.
 *
 * Every action in the domain records one line here. The subject is stored
 * through the morph map, so the log stays readable — "expense_category",
 * not a namespace that changes when the code is reorganised.
 *
 * The code writes a change as one list of pairs — field => from/to — and
 * the row stores it as two columns, old_values and new_values. That is
 * deliberate in both directions. The pair is what a caller actually has
 * in front of it, and writing it as one list is what makes it impossible
 * for the two sides to end up with different fields in them; the two
 * columns are what §12 of the specification asks for, and what anything
 * reading the trail later — a report, an export, another system — expects
 * to find. The translation happens here and nowhere else (D-074).
 *
 * A line may also carry a reason: words from the person, for a change the
 * system does not consider routine. PeriodGuard is what demands one, for
 * anything that touches a closed month (P12.11).
 */
class ActivityLogger
{
    /**
     * Columns that never reach the trail.
     *
     * Three kinds: the key, which the line already carries as subject_id;
     * the timestamps and the two "by" columns, which the line itself says
     * better (who, when); and the secrets, which a trail must not hold at
     * all — a log that carries password hashes is a log that leaks them.
     *
     * @var list<string>
     */
    public const IGNORED = [
        'id',
        'password',
        'remember_token',
        'created_at',
        'updated_at',
        'deleted_at',
        'created_by',
        'updated_by',
    ];

    /**
     * The module a line is about when there is no row to point at.
     *
     * The settings are key and value, not records — nothing to morph to,
     * so the name is written down here instead of derived from a class.
     */
    public const SETTINGS = 'setting';

    /**
     * How much of a reason is kept, matching the column.
     */
    public const REASON_LIMIT = 500;

    /**
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    public function record(string $action, ?Model $subject = null, array $changes = [], ?string $reason = null): void
    {
        $this->write(
            action: $action,
            subjectType: $subject?->getMorphClass(),
            subjectId: $subject?->getKey(),
            changes: $changes,
            reason: $reason,
        );
    }

    /**
     * The same, for a module whose rows are not models.
     *
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    public function recordOn(string $module, string $action, array $changes = [], ?string $reason = null): void
    {
        $this->write(
            action: $action,
            subjectType: $module,
            subjectId: null,
            changes: $changes,
            reason: $reason,
        );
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
            if (in_array($field, self::IGNORED, true)) {
                continue;
            }

            $changes[$field] = [
                'from' => $this->value($model->getOriginal($field)),
                'to' => $this->value($model->getAttribute($field)),
            ];
        }

        return $changes;
    }

    /**
     * A row that has just come into existence, as pairs out of nothing.
     *
     * The whole record rather than a field or two of it: a created line
     * whose values are the amount and nothing else cannot answer what was
     * recorded, which is the one question asked of a trail (§3-1). The
     * same shape serves a restore — a row coming back is a row arriving.
     *
     * @return array<string, array{from: null, to: mixed}>
     */
    public function arriving(Model $model): array
    {
        $values = [];

        foreach ($this->attributes($model) as $field => $value) {
            $values[$field] = ['from' => null, 'to' => $value];
        }

        return $values;
    }

    /**
     * And a row on its way out, as pairs into nothing.
     *
     * Read before the delete, so the trail keeps the figures rather than
     * an id that points at a row nobody can fetch any more.
     *
     * @return array<string, array{from: mixed, to: null}>
     */
    public function departing(Model $model): array
    {
        $values = [];

        foreach ($this->attributes($model) as $field => $value) {
            $values[$field] = ['from' => $value, 'to' => null];
        }

        return $values;
    }

    /**
     * The record as the trail keeps it: every stored column but the ones
     * above, each one already in a shape JSON can hold.
     *
     * The columns are the ones the row actually has, and each value is
     * read through its cast rather than raw — so a flag is true and false
     * rather than 1 and 0, a date is a date, and an amount keeps the two
     * decimal places it is stored with.
     *
     * @return array<string, mixed>
     */
    private function attributes(Model $model): array
    {
        $values = [];

        foreach (array_keys($model->getAttributes()) as $field) {
            if (in_array($field, self::IGNORED, true)) {
                continue;
            }

            $values[$field] = $this->value($model->getAttributeValue($field));
        }

        return $values;
    }

    /**
     * One line, with the pairs split into the two columns.
     *
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    private function write(
        string $action,
        ?string $subjectType,
        int|string|null $subjectId,
        array $changes,
        ?string $reason,
    ): void {
        $old = [];
        $new = [];

        foreach ($changes as $field => $pair) {
            $old[$field] = $this->value($pair['from'] ?? null);
            $new[$field] = $this->value($pair['to'] ?? null);
        }

        $reason = trim((string) $reason);

        DB::table('activity_logs')->insert([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'old_values' => $this->encode($old),
            'new_values' => $this->encode($new),
            'reason' => $reason === '' ? null : Str::limit($reason, self::REASON_LIMIT, ''),
            'ip' => Request::ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * A value in a shape the column can hold and a reader can read.
     *
     * Enums go in as the value that is stored, dates as the text that is
     * stored, and a date with no time on it keeps it that way — a period
     * written as a midnight timestamp is a time nobody meant.
     */
    private function value(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof DateTimeInterface) {
            $date = Carbon::instance($value);

            return $date->toTimeString() === '00:00:00'
                ? $date->toDateString()
                : $date->toDateTimeString();
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function encode(array $values): ?string
    {
        return $values === []
            ? null
            : json_encode($values, JSON_UNESCAPED_UNICODE);
    }
}
