<?php

namespace App\Imports;

use App\Domain\Access\Enums\Ability;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The record of what was imported, and of what was refused.
 *
 * Written through the query builder rather than through a model, the same
 * way `ActivityLogger` writes the trail: this is a log of what was done
 * to the data and not part of the data, which is also why a restore wipes
 * neither of them (D-055).
 *
 * One row per uploaded file, and it is written **in three stages**: it
 * appears as `previewed` the first time the reader previews that file,
 * it is updated as the mapping is corrected and previewed again, and it
 * ends as `imported` or `failed` when they confirm. So the table answers
 * two questions and not one: what was imported, and what somebody tried
 * to import and walked away from.
 *
 * The finishing write happens **outside** the transaction, always. A
 * batch recorded inside an "all or nothing" import would be rolled back
 * along with the rows, which would erase the only record that the attempt
 * ever happened — exactly when there is most to explain (D-058).
 */
final class Batches
{
    public const EXPENSES = 'expenses';

    /** What a restore is recorded as, beside the five templates. */
    public const BACKUP = 'backup';

    /**
     * How many rejected rows are kept with the batch.
     *
     * A file where every one of forty thousand rows is wrong is a file
     * whose first fifty lines already say why, and a JSON column holding
     * all forty thousand reasons is a log nobody can open. The counts
     * above it stay exact, and the error file says it was cut.
     */
    public const MAX_ERRORS = 500;

    /**
     * The batch a file's rows are marked with: there before they are,
     * because each of them points at it.
     */
    public function open(?int $id, string $fileName, ImportKind $kind): int
    {
        return $this->save($id, [
            'file_name' => mb_substr($fileName, 0, 255),
            'type' => $kind->value,
            'status' => 'pending',
        ]);
    }

    /**
     * What a template's file came to, in its preview or for good.
     */
    public function ran(int $id, TemplateRun $run, string $status): void
    {
        DB::table('import_batches')->where('id', $id)->update([
            'status' => $status,
            'rows_total' => $run->rows,
            'rows_imported' => $run->kept ? $run->written : 0,
            'rows_failed' => count($run->failures),
            'errors' => $this->errors($run->failures),
            'reconciliation' => self::encode($run->reconciliation),
            'updated_at' => now(),
        ]);
    }

    public function cancelled(int $id): void
    {
        DB::table('import_batches')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
    }

    /**
     * What was imported, the latest first.
     *
     * @return LengthAwarePaginator<int, stdClass>
     */
    public function imported(int $perPage): LengthAwarePaginator
    {
        return DB::table('import_batches')
            ->leftJoin('users', 'users.id', '=', 'import_batches.user_id')
            ->whereIn('import_batches.status', ['imported', 'cancelled'])
            ->where('import_batches.type', '!=', self::BACKUP)
            ->select('import_batches.*', 'users.name as user_name')
            ->orderByDesc('import_batches.id')
            ->paginate($perPage);
    }

    /**
     * A batch for whoever may read it: the one who imported it, and the
     * general manager.
     */
    public function readable(int $id): ?stdClass
    {
        if (Auth::user()?->allows(Ability::ManageSettings)) {
            $batch = DB::table('import_batches')->where('id', $id)->first();

            return $batch instanceof stdClass ? $batch : null;
        }

        return $this->own($id);
    }

    public function reconciliation(stdClass $batch): ?Reconciliation
    {
        $lines = json_decode((string) ($batch->reconciliation ?? ''), true);

        return is_array($lines) ? new Reconciliation($lines) : null;
    }

    /**
     * Record, or update, the dry run for this file.
     *
     * @return int the batch id, to be carried through the rest of the wizard
     */
    public function previewed(?int $id, string $fileName, Preview $preview): int
    {
        return $this->save($id, [
            'file_name' => mb_substr($fileName, 0, 255),
            'type' => self::EXPENSES,
            'status' => 'previewed',
            'rows_total' => $preview->rows,
            'rows_imported' => 0,
            'rows_failed' => $preview->invalid,
            'errors' => $this->errors($preview->failures),
            'reconciliation' => self::encode($preview->reconciliation),
        ]);
    }

    /**
     * Close the batch with what the import actually did.
     */
    public function finished(?int $id, string $fileName, Outcome $outcome): int
    {
        return $this->save($id, [
            'file_name' => mb_substr($fileName, 0, 255),
            'type' => self::EXPENSES,
            'status' => $outcome->status(),
            'rows_total' => $outcome->rows,
            'rows_imported' => $outcome->imported,
            'rows_failed' => $outcome->failed,
            'errors' => $this->errors($outcome->failures),
            'reconciliation' => self::encode($outcome->reconciliation),
        ]);
    }

    /**
     * A restore is one line too: no rows mapped and nothing to fail, but
     * "the whole database was replaced on Tuesday" is the single most
     * important thing this table can be holding (D-060).
     */
    public function restored(string $fileName, int $expenses, int $categories): int
    {
        return $this->save(null, [
            'file_name' => mb_substr($fileName, 0, 255),
            'type' => self::BACKUP,
            'status' => 'imported',
            'rows_total' => $expenses + $categories,
            'rows_imported' => $expenses + $categories,
            'rows_failed' => 0,
            'errors' => null,
        ]);
    }

    /**
     * One batch, if it belongs to whoever is asking.
     *
     * Scoped to the account for the same reason the exports are kept in a
     * directory per account: the error file carries rows out of the
     * company's ledger, and an id in a URL is not a permission.
     */
    public function own(int $id): ?stdClass
    {
        $batch = DB::table('import_batches')
            ->where('id', $id)
            ->where('user_id', Auth::id())
            ->first();

        return $batch instanceof stdClass ? $batch : null;
    }

    /**
     * The rows that did not go in, as the error file lists them.
     *
     * @return list<array{row: int, reason: string}>
     */
    public function failures(stdClass $batch): array
    {
        $decoded = json_decode((string) ($batch->errors ?? ''), true);

        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_map(
            fn (array $failure) => [
                'row' => (int) ($failure['row'] ?? 0),
                'reason' => (string) ($failure['reason'] ?? ''),
                'cells' => array_map('strval', (array) ($failure['cells'] ?? [])),
            ],
            array_filter($decoded, 'is_array'),
        ));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function save(?int $id, array $attributes): int
    {
        $attributes['updated_at'] = now();

        if ($id !== null && DB::table('import_batches')->where('id', $id)->exists()) {
            DB::table('import_batches')->where('id', $id)->update($attributes);

            return $id;
        }

        return (int) DB::table('import_batches')->insertGetId($attributes + [
            'user_id' => Auth::id(),
            'created_at' => now(),
        ]);
    }

    /**
     * The row number and the reason, and nothing else.
     *
     * Not the row's contents: this table is read months later by somebody
     * asking what happened, and a column holding the amounts and names
     * out of a rejected row would be a second, unmanaged copy of the
     * company's data sitting in a log.
     *
     * @param  list<Draft>  $failures
     */
    private function errors(array $failures): ?string
    {
        if ($failures === []) {
            return null;
        }

        return json_encode(
            array_map(fn (Draft $draft) => [
                'row' => $draft->number,
                'reason' => $draft->reason(),
                // The row as the file had it, so the error file can be
                // corrected and sent back (Annex C).
                'cells' => $draft->cells,
            ], array_slice($failures, 0, self::MAX_ERRORS)),
            JSON_UNESCAPED_UNICODE,
        );
    }

    private static function encode(?Reconciliation $reconciliation): ?string
    {
        return $reconciliation === null ? null : (string) json_encode($reconciliation->lines, JSON_UNESCAPED_UNICODE);
    }
}
