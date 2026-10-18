<?php

namespace App\Domain\Expenses\DTOs;

/**
 * One point on a series: the key it is grouped by, how it should read,
 * and the amount.
 */
final readonly class SeriesPoint
{
    public function __construct(
        public string $key,
        public string $label,
        public string $value,
        public ?int $count = null,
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
        ];
    }
}
