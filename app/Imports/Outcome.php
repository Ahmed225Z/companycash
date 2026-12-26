<?php

namespace App\Imports;

/**
 * What an import did.
 *
 * `rolledBack` is not the same thing as `imported === 0`, and the
 * difference is what the screen has to say out loud: a file whose every
 * row was bad imported nothing, and a file with one bad row in "all or
 * nothing" also imported nothing — but in the second case the good rows
 * were read, found good, written, and then deliberately undone. Telling
 * the reader "0 rows" without telling them which of the two happened
 * would leave them to guess whether to fix the file or change the mode.
 */
final readonly class Outcome
{
    /**
     * @param  list<Draft>  $failures  every row that did not go in, with its reasons
     */
    public function __construct(
        public int $rows,
        public int $imported,
        public int $failed,
        public array $failures,
        public int $categoriesCreated,
        public bool $rolledBack,
        public ?int $batchId = null,
        public ?Reconciliation $reconciliation = null,
    ) {}

    /**
     * The same outcome, now that the batch it was recorded as has an id.
     *
     * The record is written after the transaction and the outcome is what
     * decides its contents, so the id cannot be known when the outcome is
     * built — and the alternative to copying it here is a mutable field on
     * something every screen reads.
     */
    public function withBatch(int $batchId): self
    {
        return new self(
            rows: $this->rows,
            imported: $this->imported,
            failed: $this->failed,
            failures: $this->failures,
            categoriesCreated: $this->categoriesCreated,
            rolledBack: $this->rolledBack,
            batchId: $batchId,
            reconciliation: $this->reconciliation,
        );
    }

    public function status(): string
    {
        return $this->imported > 0 ? 'imported' : 'failed';
    }

    public function hasFailures(): bool
    {
        return $this->failures !== [];
    }
}
