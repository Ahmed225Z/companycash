<?php

namespace App\Domain\Expenses\DTOs;

use Illuminate\Support\Collection;

/**
 * The categories that moved most since the period before, in both
 * directions, biggest move first.
 */
final readonly class MoversDigest
{
    /**
     * @param  Collection<int, CategoryMovement>  $up
     * @param  Collection<int, CategoryMovement>  $down
     */
    public function __construct(
        public Collection $up,
        public Collection $down,
    ) {}

    public function isEmpty(): bool
    {
        return $this->up->isEmpty() && $this->down->isEmpty();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'up' => $this->up->map(fn (CategoryMovement $movement) => $movement->toArray())->values()->all(),
            'down' => $this->down->map(fn (CategoryMovement $movement) => $movement->toArray())->values()->all(),
        ];
    }
}
