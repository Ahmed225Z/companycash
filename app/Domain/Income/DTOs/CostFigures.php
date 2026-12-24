<?php

namespace App\Domain\Income\DTOs;

/**
 * What one direct cost line comes to, worked out.
 *
 * Three figures and not one, because §6-أ's equation has to be readable
 * after the fact: what the line was in pounds, the factor the rules
 * produced on that day, and the cost those two make. The middle one is
 * what turns "4,696.80" from a number into an answer.
 *
 * Strings, like every other amount in the system (App\Support\Money): a
 * figure that has been through a float is a figure that rounds
 * differently depending on where it has been.
 */
final readonly class CostFigures
{
    public function __construct(
        /** The line's own amount in pounds: amount × fx_rate. */
        public string $amountEgp,
        /** The factor §6-أ's rule produced, four decimals. */
        public string $multiplierApplied,
        /** What it costs the company: amountEgp × multiplierApplied. */
        public string $costEgp,
    ) {}

    /**
     * The three figures as the columns that store them.
     *
     * @return array<string, string>
     */
    public function columns(): array
    {
        return [
            'amount_egp' => $this->amountEgp,
            'multiplier_applied' => $this->multiplierApplied,
            'cost_egp' => $this->costEgp,
        ];
    }
}
