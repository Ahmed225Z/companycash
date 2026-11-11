<?php

namespace App\Exports;

use App\Jobs\BuildExport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one way out of the system.
 *
 * Every export goes through here, and the only decision it makes is the
 * one no screen should have to: whether the file can be built inside the
 * request. Below the threshold the browser gets it now; above it a worker
 * writes it to the private disk and the tray in the topbar offers it when
 * it is there. The screen asks for a file and is told which of the two
 * happened — that is the whole of its involvement.
 *
 * The count comes before any row is read, which is why SheetBuilder has
 * two methods: a count query decides, and the work happens afterwards in
 * whichever of the two places it belongs.
 */
class Exporter
{
    /**
     * Whether this export is too big to answer inside the request.
     */
    public function queues(SheetBuilder $builder): bool
    {
        $threshold = (int) config('exports.queue_threshold');

        return $threshold > 0 && $builder->rowCount() > $threshold;
    }

    /**
     * Build the file now and hand it to the browser.
     */
    public function download(SheetBuilder $builder, ExportFormat $format): Response
    {
        return $format->writer()->download($builder->sheet());
    }

    /**
     * Hand the work to a worker, to be collected from the tray.
     *
     * The locale travels with it: a queue runs with no request behind it,
     * and a file whose headings came out in the wrong language is a file
     * somebody has to ask for again.
     */
    public function queue(SheetBuilder $builder, ExportFormat $format, int $userId): void
    {
        BuildExport::dispatch($builder, $format, $userId, app()->getLocale());
    }

    /**
     * Build the file on the disk and return where it was put.
     */
    public function write(SheetBuilder $builder, ExportFormat $format, int $userId): string
    {
        $sheet = $builder->sheet();

        $path = $this->directory($userId).'/'.$this->name($sheet, $format);

        $format->writer()->store($sheet, $path, $this->disk());

        return $path;
    }

    /**
     * The finished files waiting for this account, newest first.
     *
     * The disk is the record. There is no row anywhere saying an export
     * is ready, because the file being there is what "ready" means — and
     * a row that says so while the file is missing is a worse answer than
     * no row at all.
     *
     * @return list<array{name: string, label: string, size: int, at: Carbon}>
     */
    public function ready(int $userId): array
    {
        $disk = Storage::disk($this->disk());
        $directory = $this->directory($userId);

        if (! $disk->exists($directory)) {
            return [];
        }

        return collect($disk->files($directory))
            ->map(fn (string $path) => [
                'name' => basename($path),
                'label' => Dataset::ofFile(basename($path))?->label() ?? basename($path),
                'size' => $disk->size($path),
                'at' => Carbon::createFromTimestamp($disk->lastModified($path)),
            ])
            ->sortByDesc(fn (array $file) => $file['at']->getTimestamp())
            ->take((int) config('exports.tray_limit'))
            ->values()
            ->all();
    }

    /**
     * One finished file, if this account has it.
     *
     * The name is taken as a name and nothing else — the directory it is
     * read from is the account's own, so a name dressed up as a path
     * cannot reach anybody else's exports.
     */
    public function path(int $userId, string $name): ?string
    {
        $path = $this->directory($userId).'/'.basename($name);

        return Storage::disk($this->disk())->exists($path) ? $path : null;
    }

    public function disk(): string
    {
        return (string) config('exports.disk');
    }

    public function directory(int $userId): string
    {
        return config('exports.directory').'/'.$userId;
    }

    /**
     * The file name a stored export carries.
     *
     * The dataset comes first so the tray can tell what a file is without
     * opening it, and the moment it was built is on the end so that two
     * exports of the same month do not land on top of each other.
     */
    private function name(Sheet $sheet, ExportFormat $format): string
    {
        return $sheet->fileName.'-'.now()->format('Ymd-His').'.'.$format->extension();
    }
}
