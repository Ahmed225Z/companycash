<?php

namespace App\Domain\Expenses\DTOs;

use App\Domain\Expenses\Enums\LimitPeriod;
use App\Domain\Expenses\Enums\LimitStatus;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Where one category stands against its limits for one period.
 *
 * Nothing here blocks anything. Exceeded is a statement of fact the
 * interface keeps showing, with the overspend already worked out, while
 * the expense that caused it is saved like any other.
 */
final readonly class LimitReport
{
    public function __construct(
        public int $categoryId,
        public LimitStatus $status,
        public LimitPeriod $period,
        public Carbon $periodStart,
        public Carbon $periodEnd,
        public string $spent,
        public ?string $min,
        public ?string $max,
        /** How much of the maximum is left, never below zero; null without a maximum. */
        public ?string $remaining,
        /** How far past the maximum the spending went; 0.00 when it has not. */
        public string $overAmount,
        /** How far short of the minimum the spending is; 0.00 when it is not. */
        public string $shortfall,
        /** Share of the maximum already spent; 0 without a maximum. */
        public float $percentUsed,
        public bool $includesChildren,
        /** True when a period override supplied the figures instead of the category. */
        public bool $fromOverride,
    ) {}

    public function isExceeded(): bool
    {
        return $this->status === LimitStatus::Exceeded;
    }

    public function isNearMax(): bool
    {
        return $this->status === LimitStatus::NearMax;
    }

    public function isUnderMin(): bool
    {
        return $this->status === LimitStatus::UnderMin;
    }

    /**
     * Whether anything is being watched at all.
     */
    public function hasLimits(): bool
    {
        return $this->min !== null || $this->max !== null;
    }

    /**
     * Whether the person using the system should be told about this.
     */
    public function needsAttention(): bool
    {
        return $this->isExceeded() || $this->isNearMax() || $this->isUnderMin();
    }

    /**
     * How much of the period has gone by: 0 on its first day, 1 on its
     * last.
     */
    public function elapsedShare(DateTimeInterface|string|null $on = null): float
    {
        $on = $on === null ? today() : Carbon::parse($on)->startOfDay();

        $days = (int) $this->periodStart->diffInDays($this->periodEnd) + 1;

        if ($days <= 1) {
            return 1.0;
        }

        $gone = (int) $this->periodStart->diffInDays($on) + 1;

        return max(0.0, min(1.0, $gone / $days));
    }

    /**
     * Whether the period is far enough along for a shortfall to mean
     * anything.
     *
     * A monthly minimum is unmet on the first of the month by definition,
     * and saying so then is noise rather than information — the spec puts
     * the minimum indicator "at the end of the period". The status itself
     * is unaffected: this only decides when the blue line is worth
     * showing.
     */
    public function periodEnding(float $threshold = 0.8, DateTimeInterface|string|null $on = null): bool
    {
        return $this->elapsedShare($on) >= $threshold;
    }

    /**
     * Semantic colour for badges, bars and banners.
     */
    public function tone(): string
    {
        return $this->status->tone();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'category_id' => $this->categoryId,
            'status' => $this->status->value,
            'period' => $this->period->value,
            'period_start' => $this->periodStart->toDateString(),
            'period_end' => $this->periodEnd->toDateString(),
            'spent' => $this->spent,
            'min' => $this->min,
            'max' => $this->max,
            'remaining' => $this->remaining,
            'over_amount' => $this->overAmount,
            'shortfall' => $this->shortfall,
            'percent_used' => $this->percentUsed,
            'includes_children' => $this->includesChildren,
            'from_override' => $this->fromOverride,
        ];
    }
}
