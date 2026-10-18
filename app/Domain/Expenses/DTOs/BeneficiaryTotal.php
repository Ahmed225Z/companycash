<?php

namespace App\Domain\Expenses\DTOs;

/**
 * What one person or supplier received in a period.
 *
 * Advances are the reason this exists: "Advances" as a figure says little,
 * while "Ahmed Ashraf took 3,500 across two advances" says everything.
 */
final readonly class BeneficiaryTotal
{
    public function __construct(
        public string $name,
        public string $value,
        public int $count,
        public ?string $lastSpentAt,
        public float $share,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'value' => $this->value,
            'count' => $this->count,
            'last_spent_at' => $this->lastSpentAt,
            'share' => $this->share,
        ];
    }
}
