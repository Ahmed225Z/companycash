<?php

namespace App\Livewire\Exports;

use App\Exports\Exporter;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Where a queued export turns up when it is ready.
 *
 * A big file is built by a worker, so the click that asked for it cannot
 * be the thing that delivers it. This sits in the topbar on every screen,
 * holds the finished files for this account and says when a new one has
 * landed — which is the notification the specification asks for, in the
 * one place a reader is already looking.
 *
 * It polls, but only while it is waiting. A screen that queued an export
 * tells it so, and from then until the file appears it asks the disk
 * every few seconds; the rest of the time it costs one directory listing
 * per page like any other widget in the bar. Polling a queue nobody is
 * using would be a request every three seconds for the life of the tab.
 *
 * Nothing records that an export is ready: the file on the disk is what
 * ready means, so there is no row to go stale and nothing to clean up if
 * a worker dies halfway (see Exporter::ready).
 */
class Tray extends Component
{
    /** What a screen dispatches when it has queued an export. */
    public const QUEUED = 'export-queued';

    /**
     * Whether a file is being built right now.
     *
     * Forgotten on a reload, deliberately: what is worth keeping is the
     * files themselves, and they are on the disk. A reader who refreshes
     * mid-export sees the tray stop watching and the file appear in it on
     * their next visit, which is the honest version of what happened.
     */
    public bool $waiting = false;

    /** How many files there were when the wait started. */
    public int $before = 0;

    #[On(self::QUEUED)]
    public function queued(Exporter $exporter): void
    {
        $this->before = count($exporter->ready($this->userId()));
        $this->waiting = true;
    }

    /**
     * Has it arrived yet?
     *
     * Counting is enough: a file can only appear in this directory
     * because a worker finished writing one.
     */
    public function check(Exporter $exporter): void
    {
        if (! $this->waiting) {
            return;
        }

        if (count($exporter->ready($this->userId())) <= $this->before) {
            return;
        }

        $this->waiting = false;

        $this->dispatch('toast', message: __('exports.messages.ready'), variant: 'success');
    }

    public function render(Exporter $exporter): View
    {
        $files = $exporter->ready($this->userId());

        return view('livewire.exports.tray', [
            'files' => array_map(fn (array $file) => [
                'name' => $file['name'],
                'label' => $file['label'],
                'size' => Format::number(max(1, (int) round($file['size'] / 1024))),
                'at' => Format::dateTime($file['at']),
            ], $files),
            'count' => count($files),
        ]);
    }

    private function userId(): int
    {
        return (int) auth()->id();
    }
}
