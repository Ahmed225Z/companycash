<?php

namespace App\Domain\Expenses\DTOs;

use Illuminate\Support\Collection;

/**
 * Everything the company pays for monthly, and what that adds up to over
 * a year — the figure nobody adds up until someone asks.
 */
final readonly class SubscriptionsDigest
{
    /**
     * @param  Collection<int, SubscriptionRow>  $rows
     */
    public function __construct(
        public Collection $rows,
        public string $monthlyTotal,
        public string $projectedAnnual,
    ) {}

    public function count(): int
    {
        return $this->rows->count();
    }

    public function isEmpty(): bool
    {
        return $this->rows->isEmpty();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'count' => $this->count(),
            'monthly_total' => $this->monthlyTotal,
            'projected_annual' => $this->projectedAnnual,
            'rows' => $this->rows->map(fn (SubscriptionRow $row) => $row->toArray())->values()->all(),
        ];
    }
}
