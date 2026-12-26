<?php

namespace App\Imports;

use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The one way data gets into the system from a file.
 *
 * Two methods, and they are the same method. `preview` parses the file
 * with nothing to write to; `import` parses it inside a transaction and
 * records what it parses. The parsing, the mapping, the category paths
 * and the reasons a row is refused are one code path used twice — which
 * is the only way the acceptance criterion can be true rather than nearly
 * true: what the preview showed is what the import does (D-057).
 *
 * Rows go in through `CreateExpense`, one call per row, exactly as the
 * form does. That costs a limit reading per row that nobody will look at,
 * and it is worth it: the action owns the currency default, the activity
 * trail and the observers that keep the analytics cache honest, and an
 * importer writing rows straight into the table would be a second way
 * into the ledger with its own bugs. If a file ever grows large enough
 * for that cost to matter, the work belongs in a queued job — the same
 * answer the exports came to in D-051 — and not in a shortcut past the
 * action.
 *
 * Nothing here decides what to do about a bad row. `ImportMode` is the
 * reader's choice, made on the preview screen with the count in front of
 * them, and this obeys it.
 */
class Importer
{
    /** How many rows the preview shows. The specification names the figure. */
    public const SAMPLE = 20;

    public function __construct(
        private readonly CreateExpense $expenses,
        private readonly Batches $batches,
    ) {}

    /**
     * Read the whole file and write none of it.
     *
     * The whole file and not the sample: the number the reader has to
     * have before agreeing to anything is how many rows are wrong in the
     * *file*, and a count taken from the first twenty rows would be a
     * count of the first twenty rows.
     */
    public function preview(Table $table, Mapping $mapping, bool $createMissing): Preview
    {
        $categories = app(CategoryResolver::class)->load();
        $parser = new RowParser($categories);

        $repeats = new Repeats;

        $sample = [];
        $failures = [];
        $valid = 0;
        $file = [];
        $accepted = [];

        foreach ($table->rows as $index => $row) {
            $draft = $parser->parse($row, $table->rowNumber($index), $mapping, $createMissing, write: false);
            $draft = $this->once($draft, $repeats);

            self::tally($draft, $row, $file);

            if ($draft->ok()) {
                $valid++;
                self::tally($draft, $row, $accepted);
            } else {
                $failures[] = $draft;
            }

            if (count($sample) < self::SAMPLE) {
                $sample[] = $draft;
            }
        }

        return new Preview(
            rows: $table->count(),
            valid: $valid,
            invalid: count($failures),
            sample: $sample,
            failures: $failures,
            newCategories: $categories->newPaths(),
            // Nothing has been written, so what the system would hold is
            // what it holds and what this file would add.
            reconciliation: self::reconcile($file, $accepted),
        );
    }

    /**
     * Read the file and record it.
     *
     * The transaction covers everything the import creates, the
     * categories included: a rollback in "all or nothing" leaves no new
     * category behind from a file that never imported, which it would if
     * the tree were filled in first and the expenses second.
     */
    public function import(
        Table $table,
        Mapping $mapping,
        bool $createMissing,
        ImportMode $mode,
        string $fileName,
        ?int $batchId = null,
    ): Outcome {
        $categories = app(CategoryResolver::class)->load();
        $parser = new RowParser($categories);
        $batchId = $this->batches->open($batchId, $fileName, ImportKind::Expenses);
        $repeats = new Repeats($batchId);

        $file = [];
        $failures = [];
        $imported = 0;
        $created = 0;
        $rolledBack = false;

        try {
            DB::transaction(function () use (
                $table, $mapping, $createMissing, $mode, $parser, $categories, $repeats, $batchId,
                &$file, &$failures, &$imported, &$created,
            ) {
                foreach ($table->rows as $index => $row) {
                    $draft = $parser->parse($row, $table->rowNumber($index), $mapping, $createMissing, write: true);
                    $draft = $this->once($draft, $repeats);
                    self::tally($draft, $row, $file);

                    if ($this->write($draft, $batchId, $failures)) {
                        $imported++;

                        continue;
                    }

                    if ($mode === ImportMode::AllOrNothing) {
                        throw new Abandoned;
                    }
                }

                $created = $categories->created();
            });
        } catch (Abandoned) {
            // Everything the transaction did is already undone — the
            // expenses and the categories it created alike. What is left
            // is the truth about why: the rows that failed, and the fact
            // that nothing went in.
            $rolledBack = true;
            $imported = 0;
            $created = 0;
        }

        $outcome = new Outcome(
            rows: $table->count(),
            imported: $imported,
            failed: count($failures),
            failures: $failures,
            categoriesCreated: $created,
            rolledBack: $rolledBack,
            reconciliation: self::reconcile($file),
        );

        // After the transaction, never inside it: see Batches.
        return $outcome->withBatch($this->batches->finished($batchId, $fileName, $outcome));
    }

    /**
     * One row, through the action — or onto the list of failures.
     *
     * The action can still refuse a row the parser passed: a category
     * deleted between the preview and the confirmation, say. That refusal
     * is a row error like any other and carries the domain's own words,
     * because the domain is where the rule is.
     *
     * @param  list<Draft>  $failures
     */
    private function write(Draft $draft, int $batch, array &$failures): bool
    {
        if (! $draft->ok()) {
            $failures[] = $draft;

            return false;
        }

        try {
            $this->expenses->handle($draft->attributes + ['is_imported' => true, 'import_batch_id' => $batch]);
        } catch (ExpenseException|PeriodException $exception) {
            $failures[] = $draft->refused($exception->getMessage());

            return false;
        }

        return true;
    }

    /**
     * The row, refused where it repeats one that has been read already.
     */
    private function once(Draft $draft, Repeats $repeats): Draft
    {
        $repeat = $draft->ok() ? $repeats->find($draft) : null;

        return $repeat === null ? $draft : $draft->refused($repeat);
    }

    /**
     * Add a row to its month, where it says a day and a figure. A total
     * row is not one: it is the rows above it over again.
     *
     * @param  list<string>  $row
     * @param  array<string, array<string, string>>  $months
     */
    private static function tally(Draft $draft, array $row, array &$months): void
    {
        ['spent_at' => $day, 'amount' => $amount] = $draft->attributes;

        if ($day !== null && $amount !== null && ! Rules::isTotal($row)) {
            $month = substr($day, 0, 7);
            $months[$month][''] = Money::add($months[$month][''] ?? null, $amount);
        }
    }

    /**
     * The expenses month by month: §11's service is the income's, and an
     * expense has none.
     *
     * @param  array<string, array<string, string>>  $file
     * @param  array<string, array<string, string>>  $more  what is not in the table yet
     */
    private static function reconcile(array $file, array $more = []): Reconciliation
    {
        $system = [];

        foreach (Expense::query()
            ->whereIn(DB::raw('substr(spent_at, 1, 7)'), array_map('strval', array_keys($file)))
            ->selectRaw('substr(spent_at, 1, 7) as month, SUM(amount) as total')
            ->groupByRaw('substr(spent_at, 1, 7)')
            ->toBase()
            ->get() as $row) {
            $system[$row->month][''] = Money::of($row->total);
        }

        foreach ($more as $month => $totals) {
            $system[$month][''] = Money::add($system[$month][''] ?? null, $totals['']);
        }

        return Reconciliation::between($file, $system, ['' => __('common.expenses')]);
    }
}
