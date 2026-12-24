<?php

namespace App\Livewire\Imports;

use App\Backups\InvalidBackup;
use App\Backups\Restore;
use App\Imports\Batches;
use App\Imports\Draft;
use App\Imports\Field;
use App\Imports\Importer;
use App\Imports\ImportMode;
use App\Imports\Mapping;
use App\Imports\Readers\JsonReader;
use App\Imports\SourceFormat;
use App\Imports\Table;
use App\Imports\UnreadableFile;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Upload, map, preview, confirm.
 *
 * Four steps and they are four screens, not one screen with things hidden
 * on it: each one asks a single question and the answer to it decides
 * what the next one shows. The order is the specification's, and the
 * reason for it is the third step — nothing is written until a reader has
 * seen what would be, on their own file, with their own bad rows counted.
 *
 * The component holds almost nothing. The file stays where Livewire put
 * it and is read again on each step, because the alternative — keeping a
 * parsed ten-thousand-row table in the component's state — is that table
 * travelling to the browser and back on every click. What is kept is the
 * mapping, which is nine small strings, and the summary of the last
 * preview, which is what the screen is showing.
 *
 * Reading the file three times is the trade and it is the right way
 * round: three reads of a file on local disk against a payload the size
 * of the file on every request.
 */
class Wizard extends Component
{
    use WithFileUploads;

    public const UPLOAD = 'upload';

    public const MAP = 'map';

    public const PREVIEW = 'preview';

    /** A backup is not mapped and not previewed — it is confirmed. */
    public const RESTORE = 'restore';

    public const DONE = 'done';

    /**
     * Kilobytes. Ten megabytes is a spreadsheet of some hundreds of
     * thousands of rows, which is more than this screen should be asked
     * to do inside one request — and a file that large is a backup, which
     * has its own way in.
     */
    public const MAX_KILOBYTES = 10240;

    /** How many rejected rows the screen lists before it offers the file. */
    private const LISTED_FAILURES = 10;

    /** How many of the new category paths are named on the preview. */
    private const LISTED_CATEGORIES = 6;

    public string $step = self::UPLOAD;

    /** The uploaded file, as Livewire is keeping it. */
    public mixed $file = null;

    public string $fileName = '';

    /**
     * The file's headings, to choose a column from.
     *
     * @var array<int, string>
     */
    public array $headings = [];

    /**
     * Which column is which field: the only state the reader edits.
     *
     * @var array<string, string>
     */
    public array $columns = [];

    public bool $createMissing = true;

    public string $mode = 'all';

    /** The row in `import_batches` this file is being recorded as. */
    public ?int $batchId = null;

    /**
     * What the last preview found.
     *
     * @var array<string, mixed>
     */
    public array $summary = [];

    /**
     * The first rows, as the preview table shows them.
     *
     * @var list<array<string, mixed>>
     */
    public array $sample = [];

    /**
     * The rejected rows the screen lists.
     *
     * @var list<array{row: string, reason: string}>
     */
    public array $failures = [];

    /**
     * What the import did, for the last screen.
     *
     * @var array<string, mixed>
     */
    public array $result = [];

    /**
     * A file has been chosen: read it, and decide which way it goes.
     */
    public function updatedFile(): void
    {
        $this->inspect();
    }

    /**
     * Mapping done — show what would be imported.
     */
    public function toPreview(): void
    {
        $table = $this->table();

        if ($table === null) {
            return;
        }

        $mapping = Mapping::of($this->columns, $table);

        if (! $mapping->complete()) {
            foreach ($mapping->missing() as $field) {
                $this->addError('columns.'.$field->value, __('imports.errors.unmapped', [
                    'field' => $field->label(),
                ]));
            }

            return;
        }

        $this->resetValidation();

        $preview = app(Importer::class)->preview($table, $mapping, $this->createMissing);

        // Recorded as soon as it is previewed, and updated rather than
        // added to when the mapping is corrected and previewed again:
        // one uploaded file is one batch (see Batches).
        $this->batchId = app(Batches::class)->previewed($this->batchId, $this->fileName, $preview);

        $this->summary = [
            'rows' => $preview->rows,
            'valid' => $preview->valid,
            'invalid' => $preview->invalid,
            'new_categories' => $preview->newCategoryCount(),
            'new_paths' => array_slice($preview->newCategories, 0, self::LISTED_CATEGORIES),
            'new_remaining' => max(0, $preview->newCategoryCount() - self::LISTED_CATEGORIES),
        ];

        $this->sample = array_map(fn (Draft $draft) => $this->row($draft), $preview->sample);
        $this->failures = $this->listed($preview->failures);

        $this->step = self::PREVIEW;
    }

    public function backToMapping(): void
    {
        $this->step = self::MAP;
    }

    /**
     * Do it.
     */
    public function confirm(): void
    {
        $table = $this->table();

        if ($table === null) {
            return;
        }

        $mapping = Mapping::of($this->columns, $table);

        if (! $mapping->complete()) {
            $this->step = self::MAP;

            return;
        }

        $outcome = app(Importer::class)->import(
            $table,
            $mapping,
            $this->createMissing,
            ImportMode::tryFrom($this->mode) ?? ImportMode::AllOrNothing,
            $this->fileName,
            $this->batchId,
        );

        $this->batchId = $outcome->batchId;

        $this->result = [
            'kind' => 'expenses',
            'rows' => $outcome->rows,
            'imported' => $outcome->imported,
            'failed' => $outcome->failed,
            'categories' => $outcome->categoriesCreated,
            'rolled_back' => $outcome->rolledBack,
            'has_errors' => $outcome->hasFailures(),
        ];

        $this->failures = $this->listed($outcome->failures);
        $this->step = self::DONE;

        // The expenses table and the warnings on other screens listen for
        // this, the same as they do after a form saves.
        if ($outcome->imported > 0) {
            $this->dispatch('expenses-changed');
        }

        $this->dispatch(
            'toast',
            message: $outcome->rolledBack
                ? __('imports.messages.rolled_back')
                : __('imports.messages.imported', ['count' => Format::number($outcome->imported)]),
            variant: $outcome->rolledBack ? 'danger' : 'success',
        );
    }

    /**
     * Put a backup back, replacing everything that is here now.
     *
     * The confirmation is the screen itself: a reader reaches this method
     * from a step that says, in as many words, that the current data will
     * be gone. Restoring is not an import and never merges — see D-055.
     */
    public function restore(): void
    {
        $path = $this->path();

        if ($path === null) {
            $this->startOver();

            return;
        }

        try {
            $summary = app(Restore::class)->fromJson((string) file_get_contents($path));
        } catch (InvalidBackup $exception) {
            $this->addError('file', $exception->getMessage());

            return;
        }

        app(Batches::class)->restored($this->fileName, $summary->expenses, $summary->categories);

        $this->result = [
            'kind' => 'backup',
            'accounts' => $summary->accounts,
            'categories' => $summary->categories,
            'expenses' => $summary->expenses,
            'overrides' => $summary->limitOverrides,
            'settings' => $summary->settings,
            // The income side arrives in the same file from P12.9: a
            // collection points at a client, so they travel together.
            'clients' => $summary->clients,
            'income' => $summary->incomeEntries,
        ];

        $this->step = self::DONE;

        $this->dispatch('expenses-changed');

        $this->dispatch('toast', message: __('imports.messages.restored'), variant: 'success');
    }

    /**
     * Back to an empty upload box.
     *
     * The batch id goes with it: a new file is a new batch, and the one
     * just finished is in the table whether or not this screen still
     * points at it.
     */
    public function startOver(): void
    {
        $this->reset(['file', 'fileName', 'headings', 'columns', 'batchId', 'summary', 'sample', 'failures', 'result']);

        $this->step = self::UPLOAD;

        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.imports.wizard', [
            'fields' => Field::cases(),
            'modes' => ImportMode::cases(),
            'accept' => '.'.implode(',.', array_keys(SourceFormat::EXTENSIONS)),
            'maxMegabytes' => intdiv(self::MAX_KILOBYTES, 1024),
            'errorFile' => $this->batchId === null || $this->failures === []
                ? null
                : route('data.import-errors', ['batch' => $this->batchId]),
            'templates' => [
                'xlsx' => route('data.template', ['format' => 'xlsx']),
                'csv' => route('data.template', ['format' => 'csv']),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            // The extension is read afterwards rather than by a rule: a
            // CSV arrives as text/plain from one machine and as an Excel
            // type from another, and a JSON file arrives as neither, so a
            // mime rule here would refuse files this importer reads
            // perfectly well. What the format is, is SourceFormat's
            // answer, and an unreadable file is the reader's.
            'file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return __('validation.attributes');
    }

    /**
     * Read the uploaded file and send it the way its own contents say.
     */
    private function inspect(): void
    {
        $this->resetValidation();
        $this->reset(['headings', 'columns', 'batchId', 'summary', 'sample', 'failures', 'result']);

        $this->validate();

        $this->fileName = (string) $this->file->getClientOriginalName();

        $format = SourceFormat::ofFile($this->fileName);

        if ($format === null) {
            $this->refuse(UnreadableFile::unknownFormat($this->fileName)->getMessage());

            return;
        }

        $path = $this->path();

        if ($path === null) {
            $this->refuse(UnreadableFile::unreadable()->getMessage());

            return;
        }

        if ($format === SourceFormat::Json && $this->backup($path)) {
            return;
        }

        try {
            $table = $format->reader()->read($path);
        } catch (UnreadableFile $exception) {
            $this->refuse($exception->getMessage());

            return;
        }

        $this->headings = $table->columns();
        $this->columns = Mapping::guess($table)->toArray();
        $this->step = self::MAP;
    }

    /**
     * Is this JSON file a whole backup? If so, it has its own step.
     *
     * A backup written by a version of the format this code does not read
     * is refused here rather than on the confirmation, so nobody agrees
     * to replace their data with a file that was never going to load
     * (D-060).
     */
    private function backup(string $path): bool
    {
        $reader = app(JsonReader::class);

        if (! $reader->isBackup($path)) {
            return false;
        }

        if (! $reader->supportedFormat($path)) {
            $this->refuse(InvalidBackup::unsupportedFormat($reader->format($path))->getMessage());

            return true;
        }

        $this->step = self::RESTORE;

        return true;
    }

    /**
     * The file as read for this request, or nothing — in which case the
     * screen goes back to the start, because a mapping without the file
     * it belongs to cannot be previewed or imported.
     */
    private function table(): ?Table
    {
        $path = $this->path();
        $format = SourceFormat::ofFile($this->fileName);

        if ($path === null || $format === null) {
            $this->startOver();

            $this->addError('file', UnreadableFile::unreadable()->getMessage());

            return null;
        }

        try {
            return $format->reader()->read($path);
        } catch (UnreadableFile $exception) {
            $this->startOver();

            $this->addError('file', $exception->getMessage());

            return null;
        }
    }

    private function path(): ?string
    {
        if ($this->file === null) {
            return null;
        }

        $path = $this->file->getRealPath();

        return is_string($path) && is_file($path) ? $path : null;
    }

    /**
     * Refuse the file and leave the box empty, so the next thing the
     * reader does is choose another one.
     */
    private function refuse(string $message): void
    {
        $this->reset(['file', 'headings', 'columns']);

        $this->step = self::UPLOAD;

        $this->addError('file', $message);
    }

    /**
     * One row for the preview table: what the file says, and what the
     * importer made of it.
     *
     * Formatted here and not in the view, because a figure or a date is
     * `Format`'s to write and a Blade file that formatted one of its own
     * would be a second owner of the house style (D-011, D-013).
     *
     * @return array<string, mixed>
     */
    private function row(Draft $draft): array
    {
        $date = $draft->attributes['spent_at'] ?? null;
        $amount = $draft->attributes['amount'] ?? null;

        return [
            'number' => Format::number($draft->number),
            'date' => $date === null ? $draft->cells[Field::SpentAt->value] : Format::date($date),
            'category' => $draft->categoryPath ?? '',
            'new' => $draft->newCategory,
            'title' => $draft->cells[Field::Title->value],
            'beneficiary' => $draft->cells[Field::Beneficiary->value],
            'amount' => $amount === null ? $draft->cells[Field::Amount->value] : Format::money($amount),
            'ok' => $draft->ok(),
            'reason' => $draft->reason(),
        ];
    }

    /**
     * The rejected rows this screen lists, as against the ones in the
     * file it offers.
     *
     * @param  list<Draft>  $failures
     * @return list<array{row: string, reason: string}>
     */
    private function listed(array $failures): array
    {
        return array_map(fn (Draft $draft) => [
            'row' => Format::number($draft->number),
            'reason' => $draft->reason(),
        ], array_slice($failures, 0, self::LISTED_FAILURES));
    }
}
