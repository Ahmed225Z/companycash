<?php

namespace App\Domain\Income\Actions;

use App\Domain\Approvals\Services\Approval;
use App\Domain\Income\Exceptions\IncomeException;
use App\Domain\Income\Models\IncomeDirectCost;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Models\PeriodLock;
use App\Domain\Periods\Services\PeriodGuard;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Edits a collection, and works its figures out again.
 *
 * An edit is the movement filed again, not a patch on the old figures:
 * the fields and the lines go through the same RecordIncome::settle a new
 * movement does, and the engine answers from the rates of the collection's
 * own day. That is what §15-4 needs from an edit — a March movement
 * corrected in December is still worked out with March's rates, because
 * the date on it is March and nothing in the engine reads "today".
 *
 * The lines are replaced rather than matched up one by one. They carry no
 * identity of their own anywhere in the system — nothing points at a cost
 * line, and §10 reads them through their movement — so "the three lines
 * this movement now has" is the whole of the fact, and the trail records
 * the movement's figures moving from what they were to what they are.
 *
 * The fields the form does not show are kept from the row (an imported
 * movement stays imported, the receivable it settles stays its own), and
 * the reason travels with the change — demanded where either month is
 * closed, the same way UpdateExpense asks for it (P12.11).
 *
 * The approval is read again too: an approved movement that is edited goes
 * back to waiting where it is above the threshold, and so does one whose
 * cost lines alone moved — they are approved with it (Approval::refile).
 */
class UpdateIncome
{
    public function __construct(
        private readonly RecordIncome $record,
        private readonly ActivityLogger $log,
        private readonly PeriodGuard $periods,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $costs
     *
     * @throws IncomeException
     * @throws PeriodException where a month it touches is closed and no reason was given
     */
    public function handle(IncomeEntry $entry, array $attributes, array $costs = [], ?string $reason = null): IncomeEntry
    {
        // What was not handed over stays what it was. The row's own
        // values go through settle() like everything else, so a field the
        // caller left alone is checked again rather than trusted.
        // Read from the table, not from the model in hand: a row just
        // created holds only what was written, and the columns that took
        // their defaults (is_imported, period_locked) are not on it yet.
        $stored = $entry->fresh() ?? $entry;

        $current = $stored->only(RecordIncome::FIELDS);
        $current['collected_at'] = $stored->collected_at?->toDateString();

        $settled = $this->record->settle(
            array_intersect_key($attributes, array_flip(RecordIncome::FIELDS)) + $current,
            $costs,
        );

        $this->periods->check($reason, $stored->collected_at, $settled->attributes['collected_at']);

        return DB::transaction(function () use ($entry, $stored, $settled, $reason) {
            // Onto the row as it is stored, so what counts as changed is
            // what changed and not a default the model had not read yet.
            $entry->setRawAttributes($stored->getAttributes(), true);
            $entry->fill($settled->attributes + $settled->figures->columns());
            Approval::refile($entry, $this->linesMoved($entry, $settled->costs));
            $entry->period_locked = PeriodLock::covers($entry->collected_at);
            $entry->updated_by = Auth::id();

            $changes = $this->log->pendingChanges($entry);
            $lines = $entry->costs()->count();

            $entry->save();

            $entry->costs()->delete();
            $this->record->fill($entry, $settled->costs, $settled->figures);

            // The lines have no identity to report field by field, so the
            // trail says how many there were and how many there are; the
            // figure they come to is already in the changes above.
            if ($lines !== count($settled->costs)) {
                $changes['cost_lines'] = ['from' => $lines, 'to' => count($settled->costs)];
            }

            if ($changes !== []) {
                $this->log->record('updated', $entry, $changes, $reason);
            }

            return $entry->refresh();
        });
    }

    /**
     * Whether the lines handed over are not the lines on the row.
     *
     * @param  list<array<string, mixed>>  $costs
     */
    private function linesMoved(IncomeEntry $entry, array $costs): bool
    {
        $read = fn (array $line): array => [
            (int) $line['cost_type_id'],
            Money::of($line['amount']),
            (string) $line['currency'],
            number_format((float) $line['fx_rate'], 4, '.', ''),
            (int) $line['account_id'],
            trim((string) ($line['vendor'] ?? '')),
            trim((string) ($line['note'] ?? '')),
        ];

        $before = $entry->costs()->orderBy('id')->get()
            ->map(fn (IncomeDirectCost $line) => $read($line->only(RecordIncome::COST_FIELDS)))
            ->all();

        return $before !== array_map($read, $costs);
    }
}
