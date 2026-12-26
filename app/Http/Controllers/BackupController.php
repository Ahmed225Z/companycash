<?php

namespace App\Http\Controllers;

use App\Backups\Backup;
use App\Backups\Vault;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The backup, taken now.
 *
 * A route rather than a Livewire action, which is the one way this differs
 * from every other export in the system. The four sheets are clicks
 * because they carry the filters the screen is showing at that moment
 * (D-049); a backup carries nothing, so there is no state to read off a
 * component — and a Livewire download travels back base64-encoded inside a
 * JSON response, which would hold the whole ledger in memory twice to send
 * a file that is built to be streamed (D-055).
 *
 * Behind `auth`, like the exports and the receipts: this is every figure
 * the company has, in one file.
 */
class BackupController extends Controller
{
    public function show(Backup $backup): StreamedResponse
    {
        return $backup->download();
    }

    /**
     * One of the daily ones, off the private disk (§13).
     */
    public function kept(string $name, Vault $vault): StreamedResponse
    {
        abort_unless($vault->has($name), 404);

        return $vault->disk()->download($vault->path($name), $name, ['Cache-Control' => 'no-store, private']);
    }
}
