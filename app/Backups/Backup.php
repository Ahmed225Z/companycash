<?php

namespace App\Backups;

use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Everything the system holds, in one file.
 *
 * The four exports in P8.1 are each a screen in a file, carrying that
 * screen's filters (D-049). This is the opposite of all of them: it has no
 * filters, no period and no language — it is the whole database, including
 * the rows the screens hide. Soft-deleted categories and expenses are in
 * it with their `deleted_at` intact, because a backup taken the day after
 * somebody emptied a month by mistake is worth nothing if it only holds
 * what was still on screen.
 *
 * It is written out as it is read, a few hundred expenses at a time, and
 * never assembled in memory first. That is also why it is a link rather
 * than a button on a Livewire screen: an action's download travels back
 * base64-encoded inside a JSON response, so a backup taken that way would
 * be held whole in memory twice over (D-055). There is no threshold and no
 * worker here — unlike the sheets in D-051 — because nothing in it grows
 * faster than the file is written.
 *
 * `format` on the front is the one thing a reader of this file is promised:
 * what the rest of its keys mean. Restore reads it before anything else.
 */
final class Backup
{
    /**
     * The version of the document's own shape.
     *
     * It changes when an older file would be read wrongly by today's code —
     * not when a column is added, which Shape::read already answers for.
     */
    public const FORMAT = 1;

    /** How many expenses are read, and written, at a time. */
    private const CHUNK = 500;

    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /**
     * The file, handed to the browser as it is built.
     */
    public function download(): StreamedResponse
    {
        return response()->streamDownload(
            fn () => $this->writeTo(fn (string $chunk) => print ($chunk)),
            $this->fileName(),
            [
                'Content-Type' => 'application/json; charset=UTF-8',
                // Nothing in between may hold on to a copy of the company's
                // whole ledger.
                'Cache-Control' => 'no-store, private',
            ],
        );
    }

    /**
     * Write the document, piece by piece, to whatever is collecting it.
     *
     * The envelope is written by hand rather than encoded whole, because
     * the expenses in the middle of it are the part that must not be
     * gathered up first. Everything else is small and bounded: the settings
     * are a handful of keys and the categories are three levels deep.
     *
     * @param  callable(string): void  $write
     */
    public function writeTo(callable $write): void
    {
        $write('{');
        $write($this->member('format', self::FORMAT).',');
        $write($this->member('application', __('common.app_name')).',');
        $write($this->member('generated_at', now()->toIso8601String()).',');

        // Cast so that an installation that has saved nothing writes {} and
        // not [], which is a different thing to whoever reads it back.
        $write($this->member('settings', (object) Settings::all()).',');

        $write($this->member('categories', $this->categories()).',');
        $write($this->member('limit_overrides', $this->overrides()).',');

        $write('"expenses":[');
        $this->expenses($write);
        $write(']}');
    }

    /**
     * What the file is called.
     *
     * ASCII, and the moment it was taken on the end, for the reason
     * Dataset::stem gives: a file name is read by Windows, by a mail
     * attachment and by whoever is looking through a downloads folder for
     * the backup from before the mistake.
     */
    public function fileName(): string
    {
        return 'companycash-backup-'.now()->format('Ymd-His').'.json';
    }

    /**
     * The categories, as the tree they are.
     *
     * Each node carries its own row whole — `parent_id`, `depth` and `path`
     * included — and the nesting on top of it. The two say the same thing
     * twice on purpose: the nesting is for whoever opens the file, and the
     * row is what goes back into the table (D-055).
     *
     * @return list<array<string, mixed>>
     */
    private function categories(): array
    {
        $rows = DB::table('expense_categories')
            ->orderBy('depth')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(Shape::columns('expense_categories'));

        return $this->branch($rows, null);
    }

    /**
     * One level of the tree, and everything under it.
     *
     * @param  Collection<int, object>  $rows
     * @return list<array<string, mixed>>
     */
    private function branch(Collection $rows, ?int $parent): array
    {
        return $rows
            ->filter(fn (object $row) => ($row->parent_id === null ? null : (int) $row->parent_id) === $parent)
            ->map(fn (object $row) => Shape::read('expense_categories', $row) + [
                'children' => $this->branch($rows, (int) $row->id),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function overrides(): array
    {
        return DB::table('category_limit_overrides')
            ->orderBy('id')
            ->get(Shape::columns('category_limit_overrides'))
            ->map(fn (object $row) => Shape::read('category_limit_overrides', $row))
            ->all();
    }

    /**
     * The expenses, written straight through.
     *
     * @param  callable(string): void  $write
     */
    private function expenses(callable $write): void
    {
        $separator = '';

        DB::table('expenses')
            ->select(Shape::columns('expenses'))
            ->orderBy('id')
            ->chunk(self::CHUNK, function (Collection $rows) use ($write, &$separator) {
                foreach ($rows as $row) {
                    $write($separator.$this->encode(Shape::read('expenses', $row)));

                    $separator = ',';
                }
            });
    }

    private function member(string $key, mixed $value): string
    {
        return $this->encode($key).':'.$this->encode($value);
    }

    private function encode(mixed $value): string
    {
        return (string) json_encode($value, self::JSON);
    }
}
