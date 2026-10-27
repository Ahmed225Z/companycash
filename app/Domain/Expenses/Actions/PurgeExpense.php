<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\Models\Expense;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\Storage;

/**
 * Erases an expense for good, receipt and all.
 *
 * The one operation in the system that destroys something. The row leaves
 * the table, the attached file leaves the disk, and nothing brings either
 * of them back — which is why the screen asks twice before calling this.
 *
 * The trail outlives the row on purpose: the line in activity_logs says
 * what the figure was and who erased it, and goes on saying it after the
 * expense it points at has stopped existing. A record of a deletion that
 * is deleted along with it records nothing.
 */
class PurgeExpense
{
    public function __construct(private readonly ActivityLogger $log) {}

    public function handle(Expense $expense): void
    {
        // Read before the row goes, so the trail carries the figure rather
        // than a dangling id.
        $this->log->record('deleted', $expense, [
            'amount' => ['from' => $expense->amount, 'to' => null],
            'permanent' => ['from' => false, 'to' => true],
        ]);

        $attachment = $expense->attachment_path;

        $expense->forceDelete();

        // After the row, never before: a file deleted ahead of a failed
        // delete leaves an expense pointing at nothing.
        if ($attachment !== null) {
            Storage::disk(Expense::ATTACHMENT_DISK)->delete($attachment);
        }
    }
}
