<?php

namespace App\Domain\Audit\Services;

use App\Domain\Expenses\DTOs\DateRange;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The reading side of the trail.
 *
 * ActivityLogger writes it; this reads it back. The two columns are
 * joined into one list of fields again here — old_values and new_values
 * carry the same keys, so a field is one line with a value on each side
 * of it (D-074) — and the account is named by the join rather than by a
 * question per row.
 *
 * Values are shown as they were stored and not formatted: a trail is a
 * record of what the system holds, so an amount appears as the figure in
 * the column rather than as the figure a report would draw. The three
 * values that are not text — nothing at all, and the two sides of a flag
 * — are the exception, because "" and "1" are not answers a reader can
 * use.
 */
class Trail
{
    public const PER_PAGE = 25;

    /**
     * Every kind of line, in the order the filter offers them.
     *
     * The same list as the column's own enum. Not read from the schema:
     * the order here is the one a reader expects, and a list the screen
     * draws is a decision rather than a reflection of the database.
     *
     * @var list<string>
     */
    public const ACTIONS = ['created', 'updated', 'deleted', 'restored', 'imported', 'exported'];

    /**
     * One page of the trail, newest line first.
     *
     * @return LengthAwarePaginator<int, object>
     */
    public function lines(
        ?int $user = null,
        ?string $module = null,
        ?string $action = null,
        ?DateRange $range = null,
        int $perPage = self::PER_PAGE,
    ): LengthAwarePaginator {
        $page = $this->query($user, $module, $action, $range)
            ->orderByDesc('activity_logs.id')
            ->paginate($perPage, [
                'activity_logs.id',
                'activity_logs.user_id',
                'activity_logs.action',
                'activity_logs.subject_type',
                'activity_logs.subject_id',
                'activity_logs.old_values',
                'activity_logs.new_values',
                'activity_logs.reason',
                'activity_logs.ip',
                'activity_logs.created_at',
                'users.name as person',
            ]);

        return $page->through(fn (object $row) => $this->line($row));
    }

    /**
     * How many lines the filters match, without reading them.
     */
    public function count(
        ?int $user = null,
        ?string $module = null,
        ?string $action = null,
        ?DateRange $range = null,
    ): int {
        return $this->query($user, $module, $action, $range)->count();
    }

    /**
     * The accounts that have left a line, as the filter reads them.
     *
     * Only those: a filter offering an account with nothing behind it is
     * a filter that answers "no results" and looks broken. Deleted
     * accounts null their lines' user_id, so those lines are findable
     * only by not filtering on anybody.
     *
     * @return array<int, string>
     */
    public function people(): array
    {
        return DB::table('activity_logs')
            ->join('users', 'users.id', '=', 'activity_logs.user_id')
            ->distinct()
            ->orderBy('users.name')
            ->pluck('users.name', 'users.id')
            ->all();
    }

    /**
     * The modules a line can be about.
     *
     * The morph map is the list of the ones that are rows — it is already
     * the single place that names them (AppServiceProvider) — plus the
     * settings, which are not.
     *
     * @return list<string>
     */
    public function modules(): array
    {
        $modules = array_keys(Relation::morphMap() ?: []);

        sort($modules);

        return [...$modules, ActivityLogger::SETTINGS];
    }

    private function query(?int $user, ?string $module, ?string $action, ?DateRange $range): Builder
    {
        $query = DB::table('activity_logs')
            ->leftJoin('users', 'users.id', '=', 'activity_logs.user_id');

        if ($user !== null) {
            $query->where('activity_logs.user_id', $user);
        }

        if ($module !== null && $module !== '') {
            $query->where('activity_logs.subject_type', $module);
        }

        if ($action !== null && $action !== '') {
            $query->where('activity_logs.action', $action);
        }

        if ($range !== null && $range->start !== null) {
            $query->where('activity_logs.created_at', '>=', $range->start->copy()->startOfDay());
        }

        if ($range !== null && $range->end !== null) {
            // The whole of the last day: a line written at four in the
            // afternoon belongs to a period that ends that day.
            $query->where('activity_logs.created_at', '<=', $range->end->copy()->endOfDay());
        }

        return $query;
    }

    /**
     * One line, with its fields joined back together.
     */
    private function line(object $row): object
    {
        return (object) [
            'id' => (int) $row->id,
            'action' => (string) $row->action,
            'module' => $row->subject_type,
            'subject_id' => $row->subject_id === null ? null : (int) $row->subject_id,
            'person' => $row->person,
            'reason' => $row->reason,
            'ip' => $row->ip,
            'at' => $row->created_at,
            'fields' => $this->fields($row),
        ];
    }

    /**
     * field => [from, to], in the order the writer recorded them.
     *
     * @return array<string, array{from: string, to: string}>
     */
    private function fields(object $row): array
    {
        $old = $this->decode($row->old_values);
        $new = $this->decode($row->new_values);

        $fields = [];

        foreach (array_keys($old + $new) as $field) {
            $fields[(string) $field] = [
                'from' => $this->text($old[$field] ?? null),
                'to' => $this->text($new[$field] ?? null),
            ];
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(mixed $json): array
    {
        $values = json_decode((string) $json, true);

        return is_array($values) ? $values : [];
    }

    /**
     * A stored value as a reader sees it.
     */
    private function text(mixed $value): string
    {
        if ($value === null || $value === '') {
            return __('common.labels.none');
        }

        if (is_bool($value)) {
            return __($value ? 'common.labels.yes' : 'common.labels.no');
        }

        if (is_array($value)) {
            return (string) json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return (string) $value;
    }
}
