<?php

namespace App\Domain\Income\Actions;

use App\Domain\Income\Models\IncomeEntry;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\Storage;

/**
 * Erases a collection for good: the row, its cost lines and its invoice.
 *
 * The lines go with the row because the foreign key cascades — they
 * describe one collection's net and mean nothing without it. The file
 * goes after the row and never before, so a delete that fails leaves a
 * movement that still has its invoice. And the trail outlives all three,
 * for the reason PurgeExpense gives: a record of a deletion that is
 * deleted along with it records nothing.
 */
class PurgeIncome
{
    public function __construct(private readonly ActivityLogger $log) {}

    public function handle(IncomeEntry $entry): void
    {
        $this->log->record('deleted', $entry, [
            ...$this->log->departing($entry),
            'permanent' => ['from' => false, 'to' => true],
        ]);

        $attachment = $entry->attachment_path;

        $entry->forceDelete();

        if ($attachment !== null) {
            Storage::disk(IncomeEntry::ATTACHMENT_DISK)->delete($attachment);
        }
    }
}
