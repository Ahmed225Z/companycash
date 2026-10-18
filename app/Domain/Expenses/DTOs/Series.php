<?php

namespace App\Domain\Expenses\DTOs;

use App\Support\Money;

/**
 * An ordered run of figures — a month per point, a day per point — ready
 * for a chart to draw without doing arithmetic of its own.
 */
final readonly class Series
{
    /**
     * @param  list<SeriesPoint>  $points
     */
    public function __construct(
        public array $points,
        public string $total,
        public string $max,
    ) {}

    /**
     * @param  list<SeriesPoint>  $points
     */
    public static function of(array $points): self
    {
        $values = array_map(fn (SeriesPoint $point) => $point->value, $points);

        return new self(
            points: $points,
            total: Money::sum($values),
            max: array_reduce($values, fn (string $carry, string $value) => Money::max($carry, $value), Money::ZERO),
        );
    }

    public function isEmpty(): bool
    {
        return $this->points === [];
    }

    /**
     * The last point — where a cumulative line ends up.
     *
     * A helper rather than end($series->points), which cannot be used on
     * a readonly property.
     */
    public function lastPoint(): ?SeriesPoint
    {
        return $this->points === [] ? null : $this->points[count($this->points) - 1];
    }

    /**
     * @return list<string>
     */
    public function labels(): array
    {
        return array_map(fn (SeriesPoint $point) => $point->label, $this->points);
    }

    /**
     * @return list<string>
     */
    public function values(): array
    {
        return array_map(fn (SeriesPoint $point) => $point->value, $this->points);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'points' => array_map(fn (SeriesPoint $point) => $point->toArray(), $this->points),
            'total' => $this->total,
            'max' => $this->max,
        ];
    }
}
