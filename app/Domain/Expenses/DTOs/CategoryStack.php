<?php

namespace App\Domain\Expenses\DTOs;

use App\Support\Money;

/**
 * Several categories over the same months: one x-axis, a band per
 * category, biggest first.
 *
 * The bands share the labels rather than each carrying their own, which is
 * what makes them stackable at all — a stack whose bands disagreed about
 * which month a column is would be a picture of nothing.
 */
final readonly class CategoryStack
{
    /**
     * @param  list<string>  $labels  one per column, in order
     * @param  list<CategoryBand>  $bands
     */
    public function __construct(
        public array $labels,
        public array $bands,
        public string $total,
    ) {}

    /**
     * @param  list<string>  $labels
     * @param  list<CategoryBand>  $bands
     */
    public static function of(array $labels, array $bands): self
    {
        return new self(
            labels: $labels,
            bands: $bands,
            total: Money::sum(array_map(fn (CategoryBand $band) => $band->series->total, $bands)),
        );
    }

    public function isEmpty(): bool
    {
        return $this->bands === [] || Money::isZero($this->total);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'labels' => $this->labels,
            'bands' => array_map(fn (CategoryBand $band) => $band->toArray(), $this->bands),
            'total' => $this->total,
        ];
    }
}
