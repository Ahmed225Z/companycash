<?php

namespace App\Domain\Income\DTOs;

/**
 * A movement as it would be filed, before anything is filed.
 *
 * What RecordIncome::settle hands back: the fields with the system's own
 * answers filled in (the account, the salesperson, the rate of the base
 * currency), the cost lines checked and completed in the order they were
 * given, and the figures the engine worked out from the two.
 *
 * One object for three readers — the action that records, the action that
 * edits, and the summary box the screen shows before saving (§6) — so the
 * figure somebody looked at is the figure that went into the row.
 */
final readonly class SettledIncome
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $costs
     */
    public function __construct(
        public array $attributes,
        public array $costs,
        public NetFigures $figures,
    ) {}
}
