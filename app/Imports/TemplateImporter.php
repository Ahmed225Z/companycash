<?php

namespace App\Imports;

use App\Imports\Templates\TemplateWriter;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * The four templates with fixed headings, read and written (P13.1).
 *
 * The preview is the import. Both write every row through the actions the
 * screens use, in one transaction; the preview then takes it all back. A
 * dry run that only read the file could not say which clients would be
 * new, which months are there already, or what the year would come to —
 * and §11 asks for all three before anybody confirms.
 */
final class TemplateImporter
{
    public function __construct(private readonly Batches $batches) {}

    /**
     * The headings the file should have had, or an empty list.
     *
     * @return list<string>
     */
    public static function missing(ImportKind $kind, Table $table): array
    {
        $there = array_map(fn (string $heading) => Value::key($heading), $table->headings);

        return array_values(array_filter(
            array_keys(array_filter($kind->columns())),
            fn (string $column) => ! in_array(Value::key($column), $there, true),
        ));
    }

    public function preview(ImportKind $kind, Table $table, string $fileName, bool $replace, ?int &$batch): TemplateRun
    {
        $batch = $this->batches->open($batch, $fileName, $kind);
        $run = $this->run($kind, $table, ImportMode::Partial, $replace, $batch, keep: false);

        $this->batches->ran($batch, $run, 'previewed');

        return $run;
    }

    public function import(ImportKind $kind, Table $table, string $fileName, ImportMode $mode, bool $replace, ?int &$batch): TemplateRun
    {
        $batch = $this->batches->open($batch, $fileName, $kind);
        $run = $this->run($kind, $table, $mode, $replace, $batch, keep: true);

        $this->batches->ran($batch, $run, $run->kept && $run->written > 0 ? 'imported' : 'failed');

        return $run;
    }

    private function run(ImportKind $kind, Table $table, ImportMode $mode, bool $replace, int $batch, bool $keep): TemplateRun
    {
        $writer = $kind->writer()->replacing($replace);
        $sample = $failures = $file = $seen = [];
        $written = 0;

        DB::beginTransaction();

        try {
            foreach ($table->rows as $index => $row) {
                $number = $table->rowNumber($index);
                $cells = $this->cells($kind, $table, $row);
                $errors = [];

                if (Rules::isTotal($row)) {
                    $errors[] = __('imports.errors.total_row');
                } else {
                    $this->tally($writer, $cells, $file);

                    $signature = $writer->signature($cells);
                    $errors = $this->blank($kind, $cells);

                    if (isset($seen[$signature])) {
                        $errors[] = __('imports.errors.repeated', ['row' => $seen[$signature]]);
                    }

                    if ($errors === []) {
                        $errors = $this->attempt($writer, $cells, $batch);
                    }

                    if ($errors === []) {
                        $seen[$signature] = $number;
                        $written++;
                    }
                }

                $draft = new Draft($number, [], $cells, null, false, $errors);

                if ($errors !== []) {
                    $failures[] = $draft;
                }

                if (count($sample) < Importer::SAMPLE) {
                    $sample[] = $draft;
                }
            }

            $keep = $keep && ($failures === [] || $mode === ImportMode::Partial);

            // The system's side is read before a preview is taken back,
            // so it is what the books would say. After an import that was
            // refused whole it is what they do say.
            if (! $keep && $mode === ImportMode::AllOrNothing) {
                DB::rollBack();
                DB::beginTransaction();
            }

            $reconciliation = Reconciliation::between(
                $file,
                $writer->system(array_map('strval', array_keys($file))),
                $writer->labels(),
            );

            $keep ? DB::commit() : DB::rollBack();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        return new TemplateRun(
            rows: $table->count(),
            written: $keep || $mode === ImportMode::Partial ? $written : 0,
            sample: $sample,
            failures: $failures,
            newClients: $writer->newClients(),
            conflicts: $writer->conflicts(),
            reconciliation: $reconciliation,
            kept: $keep,
        );
    }

    /**
     * Write one row, or say why not — leaving nothing of it behind: the
     * client made for a row that was then refused goes with the row.
     *
     * @param  array<string, string>  $cells
     * @return list<string>
     */
    private function attempt(TemplateWriter $writer, array $cells, int $batch): array
    {
        try {
            DB::transaction(fn () => $writer->write($cells, $batch));
        } catch (PDOException $exception) {
            // Not a refusal but a fault, and not for the reader's screen.
            throw $exception;
        } catch (RuntimeException $exception) {
            return [$exception->getMessage()];
        }

        return [];
    }

    /**
     * Add a row to the file's side of the reconciliation, where it can be
     * read at all.
     *
     * @param  array<string, string>  $cells
     * @param  array<string, array<string, string>>  $file
     */
    private function tally(TemplateWriter $writer, array $cells, array &$file): void
    {
        try {
            $figure = $writer->figure($cells);
        } catch (RowProblem) {
            return;
        }

        if ($figure !== null) {
            [$month, $group, $amount] = $figure;
            $file[$month][$group] = Money::add($file[$month][$group] ?? null, $amount);
        }
    }

    /**
     * @param  array<string, string>  $cells
     * @return list<string>
     */
    private function blank(ImportKind $kind, array $cells): array
    {
        $errors = [];

        foreach (array_keys(array_filter($kind->columns())) as $column) {
            if ($cells[$column] === '') {
                $errors[] = __('imports.errors.missing', ['field' => $column]);
            }
        }

        return $errors;
    }

    /**
     * The row by the template's own column names. A lone dash is how the
     * annex writes "nothing".
     *
     * @param  list<string>  $row
     * @return array<string, string>
     */
    private function cells(ImportKind $kind, Table $table, array $row): array
    {
        $headings = array_map(fn (string $heading) => Value::key($heading), $table->headings);
        $cells = [];

        foreach (array_keys($kind->columns()) as $column) {
            $index = array_search(Value::key($column), $headings, true);
            $text = $index === false ? '' : (Value::text($row[$index] ?? null) ?? '');

            $cells[$column] = in_array($text, ['—', '–', '-'], true) ? '' : $text;
        }

        return $cells;
    }
}
