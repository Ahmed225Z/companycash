<?php

namespace App\Domain\Income\DTOs;

/**
 * One collection, worked out: the four figures §2's second principle says
 * the system computes and stores, and the lines they were made of.
 *
 * "الإجمالي 20,000 − تكاليف 4,697 − ضريبة 0 = صافي 15,303" is §6's
 * summary box, and this is that box: the screen in P12.10 shows it before
 * saving and the action stores it afterwards, from the same object, so
 * what somebody approved is what went in.
 *
 * The figures are strings for the reason App\Support\Money gives, and
 * they are kept rather than recomputed for the reason §15-4 gives: a rate
 * that moves must not move a figure already filed.
 */
final readonly class NetFigures
{
    /**
     * @param  list<CostFigures>  $costs  one per direct cost line, in order
     */
    public function __construct(
        public string $amountEgp,
        public string $directCostEgp,
        public string $taxEgp,
        public string $netEgp,
        public array $costs = [],
    ) {}

    /**
     * The four figures as the columns that store them.
     *
     * @return array<string, string>
     */
    public function columns(): array
    {
        return [
            'amount_egp' => $this->amountEgp,
            'direct_cost_egp' => $this->directCostEgp,
            'tax_egp' => $this->taxEgp,
            'net_egp' => $this->netEgp,
        ];
    }
}
