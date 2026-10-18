<?php

namespace App\Domain\Expenses\DTOs;

/**
 * One recurring subscription and what it costs over a year at the rate
 * it has been running.
 */
final readonly class SubscriptionRow
{
    public function __construct(
        public int $categoryId,
        public string $name,
        public ?string $color,
        public string $monthlyAverage,
        public string $projectedAnnual,
        public int $payments,
        public ?string $lastPaidAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'category_id' => $this->categoryId,
            'name' => $this->name,
            'color' => $this->color,
            'monthly_average' => $this->monthlyAverage,
            'projected_annual' => $this->projectedAnnual,
            'payments' => $this->payments,
            'last_paid_at' => $this->lastPaidAt,
        ];
    }
}
