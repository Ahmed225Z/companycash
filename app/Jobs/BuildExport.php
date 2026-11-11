<?php

namespace App\Jobs;

use App\Exports\Exporter;
use App\Exports\ExportFormat;
use App\Exports\SheetBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\App;

/**
 * A big export, built away from the request.
 *
 * The builder travels as it is: it holds the filters it was made with and
 * nothing that cannot survive being serialised, which is why a sheet
 * reads its own data in `sheet()` rather than being handed a collection.
 * So the worker asks exactly the question the screen asked, and the file
 * it writes is the file that screen would have produced.
 *
 * The locale travels with it too. There is no request behind a worker, so
 * without this the headings come out in whatever the application default
 * is — and an Arabic reader who asked for an Arabic file gets an English
 * one twenty seconds later with no way to say so.
 */
class BuildExport implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly SheetBuilder $builder,
        public readonly ExportFormat $format,
        public readonly int $userId,
        public readonly string $locale,
    ) {}

    public function handle(Exporter $exporter): void
    {
        App::setLocale($this->locale);

        $exporter->write($this->builder, $this->format, $this->userId);
    }
}
