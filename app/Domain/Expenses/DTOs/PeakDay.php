<?php

namespace App\Domain\Expenses\DTOs;

/**
 * The day the most money went out in a period.
 */
final readonly class PeakDay
{
    public function __construct(
        public ?string $date,
        public string $value,
        public int $count,
    ) {}

    public static function none(): self
    {
        return new self(null, '0.00', 0);
    }

    public function exists(): bool
    {
        return $this->date !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date,
            'value' => $this->value,
            'count' => $this->count,
        ];
    }
}
