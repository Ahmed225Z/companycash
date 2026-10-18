<?php

namespace App\Domain\Expenses\DTOs;

use Illuminate\Support\Collection;

/**
 * Every category in one limit state, with the figure that summarises them.
 *
 * This is what the red banner at the top of the dashboard reads: three
 * categories over their limit, 8,400 over in total.
 */
final readonly class LimitDigest
{
    /**
     * @param  Collection<int, CategoryLimitRow>  $rows
     */
    public function __construct(
        public Collection $rows,
        /** Total overspend, or total shortfall for the minimum digest. */
        public string $total,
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
            'total' => $this->total,
            'rows' => $this->rows->map(fn (CategoryLimitRow $row) => $row->toArray())->values()->all(),
        ];
    }
}
