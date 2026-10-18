<?php

namespace App\Domain\Expenses\DTOs;

/**
 * One slice of a breakdown: what it is, how much, and how much of the whole.
 */
final readonly class BreakdownSlice
{
    public function __construct(
        public string $key,
        public string $label,
        public string $value,
        public int $count,
        public float $share,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'value' => $this->value,
            'count' => $this->count,
            'share' => $this->share,
        ];
    }
}
