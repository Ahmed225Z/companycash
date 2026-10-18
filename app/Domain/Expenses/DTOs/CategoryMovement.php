<?php

namespace App\Domain\Expenses\DTOs;

use App\Support\Money;

/**
 * How one category's spending moved against the period before.
 *
 * The movers list is what turns "we spent more this month" into "we spent
 * more this month on advances and less on marketing".
 */
final readonly class CategoryMovement
{
    public function __construct(
        public int $categoryId,
        public string $name,
        public ?string $color,
        public string $current,
        public string $previous,
        public string $change,
        public ?float $changePercent,
        public string $direction,
    ) {}

    public static function between(
        int $categoryId,
        string $name,
        ?string $color,
        string $current,
        string $previous,
    ): self {
        $change = Money::subtract($current, $previous);
        $comparison = Money::compare($current, $previous);

        return new self(
            categoryId: $categoryId,
            name: $name,
            color: $color,
            current: $current,
            previous: $previous,
            change: $change,
            changePercent: Money::isZero($previous) ? null : Money::percentOf($change, $previous),
            direction: match (true) {
                $comparison > 0 => 'up',
                $comparison < 0 => 'down',
                default => 'flat',
            },
        );
    }

    /**
     * The size of the move, ignoring which way it went.
     */
    public function magnitude(): string
    {
        return ltrim($this->change, '-');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'category_id' => $this->categoryId,
            'name' => $this->name,
            'color' => $this->color,
            'current' => $this->current,
            'previous' => $this->previous,
            'change' => $this->change,
            'change_percent' => $this->changePercent,
            'direction' => $this->direction,
        ];
    }
}
