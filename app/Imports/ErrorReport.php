<?php

namespace App\Imports;

use App\Exports\Writers\CsvWriter;
use Illuminate\Support\Carbon;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The rejected rows, as a file.
 *
 * Two columns: the row number as the file counts it, and why. That is the
 * whole report, and what is missing from it is deliberate — it does not
 * carry the contents of the rejected rows. The reader has the file open
 * in front of them; what they do not have is the reason, and a report
 * that repeated their own data back at them would be one more copy of the
 * company's ledger leaving the system for no gain.
 *
 * Written straight out rather than through a `Sheet`, because this is not
 * one of the four datasets and never will be: it belongs to one batch,
 * and `Dataset` is a list of screens (see `Dataset`). What it does borrow
 * is the byte-order mark, for the reason every CSV here carries one —
 * Excel on Windows reads a UTF-8 file without one as the local code page,
 * and these reasons are written in Arabic.
 */
final readonly class ErrorReport
{
    public function __construct(private Batches $batches) {}

    public function download(stdClass $batch): StreamedResponse
    {
        $failures = $this->batches->failures($batch);
        $missing = max(0, (int) $batch->rows_failed - count($failures));

        return response()->streamDownload(
            fn () => $this->write($failures, $missing),
            $this->fileName($batch),
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }

    /**
     * @param  list<array{row: int, reason: string}>  $failures
     */
    private function write(array $failures, int $missing): void
    {
        $handle = fopen('php://output', 'wb');

        fwrite($handle, CsvWriter::BOM);

        // The file's own columns after the two of ours, so the rows can be
        // corrected here and this same file sent back.
        $columns = array_keys($failures[0]['cells'] ?? []);

        $this->row($handle, [__('imports.report.row'), __('imports.report.reason'), ...$columns]);

        foreach ($failures as $failure) {
            $this->row($handle, [
                (string) $failure['row'],
                $failure['reason'],
                ...array_map(fn (string $column) => $failure['cells'][$column] ?? '', $columns),
            ]);
        }

        // Said in the file rather than left to be noticed: the batch kept
        // the first few hundred reasons, and the count on the screen is
        // the real one (see Batches::MAX_ERRORS).
        if ($missing > 0) {
            $this->row($handle, ['', __('imports.report.truncated', ['count' => (string) $missing])]);
        }

        fclose($handle);
    }

    /**
     * @param  resource  $handle
     * @param  list<string>  $values
     */
    private function row($handle, array $values): void
    {
        fputcsv($handle, $values, ',', '"', '');
    }

    /**
     * ASCII, with the batch and the moment in it — the same reasoning as
     * `Dataset::stem`: this name is read in a downloads folder weeks
     * later, next to the file it is about.
     */
    private function fileName(stdClass $batch): string
    {
        $at = Carbon::parse($batch->created_at ?? now())->format('Ymd-His');

        return 'import-errors-'.((int) $batch->id).'-'.$at.'.csv';
    }
}
