<?php

namespace App\Livewire\Concerns;

use App\Exports\Exporter;
use App\Exports\ExportFormat;
use App\Exports\SheetBuilder;
use App\Livewire\Exports\Tray;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a screen needs to hand its own contents over as a file.
 *
 * A screen using this says one thing — which sheet it is — and the rest
 * is settled for it: the format comes off the button, the decision to
 * answer now or to queue belongs to the Exporter, and the sheet is built
 * from the filters the screen is showing at that moment. That last part
 * is the reason the export is a click rather than a link: the filters are
 * read straight off the component, so there is no second copy of them in
 * a URL to fall out of step with what is on screen.
 *
 * Returning a response from a Livewire action is how a download is sent,
 * and returning nothing is how the queued case is: the toast says the
 * file is being prepared, and the tray in the topbar says when it is
 * there.
 */
trait ExportsData
{
    /**
     * Hand this screen over as a file.
     *
     * The format arrives from the browser, so it is read against the enum
     * rather than trusted — a click on something nobody put on the page
     * is answered with nothing at all.
     */
    public function export(string $format): ?Response
    {
        $chosen = ExportFormat::tryFrom($format);

        if ($chosen === null) {
            return null;
        }

        $exporter = app(Exporter::class);
        $builder = $this->exportBuilder();

        if (! $exporter->queues($builder)) {
            return $exporter->download($builder, $chosen);
        }

        $exporter->queue($builder, $chosen, (int) auth()->id());

        $this->dispatch('toast', message: __('exports.messages.queued'), variant: 'info');

        // The tray is a component of its own in the topbar, so it is told
        // rather than asked: it starts watching the disk from here.
        $this->dispatch(Tray::QUEUED);

        return null;
    }

    /**
     * The sheet this screen produces, with its filters in force.
     */
    abstract protected function exportBuilder(): SheetBuilder;
}
