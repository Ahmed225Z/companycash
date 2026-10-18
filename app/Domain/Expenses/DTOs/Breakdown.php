<?php

namespace App\Domain\Expenses\DTOs;

use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * A simple split of spending — by payment method, by category type, by
 * weekday — with each slice carrying its share of the whole.
 */
final readonly class Breakdown
{
    /**
     * @param  Collection<int, BreakdownSlice>  $slices
     */
    public function __construct(
        public Collection $slices,
        public string $total,
    ) {}

    /**
     * @param  array<string, array{label: string, value: string, count: int}>  $rows
     */
    public static function of(array $rows): self
    {
        $total = Money::sum(array_column($rows, 'value'));

        $slices = collect($rows)
            ->map(fn (array $row, string $key) => new BreakdownSlice(
                key: $key,
                label: $row['label'],
                value: $row['value'],
                count: $row['count'],
                share: Money::percentOf($row['value'], $total),
            ))
            ->sortByDesc(fn (BreakdownSlice $slice) => (float) $slice->value)
            ->values();

        return new self($slices, $total);
    }

    public function isEmpty(): bool
    {
        return $this->slices->isEmpty();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'slices' => $this->slices->map(fn (BreakdownSlice $slice) => $slice->toArray())->all(),
        ];
    }
}
