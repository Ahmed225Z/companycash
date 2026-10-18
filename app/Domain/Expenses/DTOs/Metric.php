<?php

namespace App\Domain\Expenses\DTOs;

use App\Support\Money;

/**
 * One figure on the dashboard, with the period before it for context.
 *
 * Spending more is not automatically bad and spending less is not
 * automatically good, so the direction is stated plainly — up, down or
 * flat — and the interface decides how to colour it.
 */
final readonly class Metric
{
    public function __construct(
        public string $value,
        public ?string $previous = null,
        public ?string $change = null,
        public ?float $changePercent = null,
        public string $direction = 'flat',
        public ?int $count = null,
    ) {}

    public static function of(string $value, ?string $previous = null, ?int $count = null): self
    {
        if ($previous === null) {
            return new self(value: $value, count: $count);
        }

        $change = Money::subtract($value, $previous);
        $comparison = Money::compare($value, $previous);

        return new self(
            value: $value,
            previous: $previous,
            change: $change,
            // Against a period that spent nothing, a percentage says
            // nothing useful, so it is left out rather than shown as a
            // meaningless jump.
            changePercent: Money::isZero($previous) ? null : Money::percentOf($change, $previous),
            direction: match (true) {
                $comparison > 0 => 'up',
                $comparison < 0 => 'down',
                default => 'flat',
            },
            count: $count,
        );
    }

    public function hasComparison(): bool
    {
        return $this->previous !== null;
    }

    public function isUp(): bool
    {
        return $this->direction === 'up';
    }

    public function isDown(): bool
    {
        return $this->direction === 'down';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'previous' => $this->previous,
            'change' => $this->change,
            'change_percent' => $this->changePercent,
            'direction' => $this->direction,
            'count' => $this->count,
        ];
    }
}
