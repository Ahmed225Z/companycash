<?php

namespace App\Domain\Expenses\DTOs;

/**
 * One square on the calendar heatmap.
 *
 * The intensity is the day's share of the busiest day in the period, so
 * a colour scale can be read straight off it.
 */
final readonly class HeatmapDay
{
    public function __construct(
        public string $date,
        public string $value,
        public int $count,
        /** 0 for a day with no spending, up to 1 for the busiest day. */
        public float $intensity,
        /** 0 = Saturday, 6 = Friday — the row the square sits on. */
        public int $weekday,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date,
            'value' => $this->value,
            'count' => $this->count,
            'intensity' => $this->intensity,
            'weekday' => $this->weekday,
        ];
    }
}
