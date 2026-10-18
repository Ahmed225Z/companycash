<?php

namespace App\Domain\Expenses\DTOs;

use App\Support\Money;

/**
 * How fast the money is going out this month, and where that lands.
 *
 * The daily average is taken over the days that have actually passed, not
 * over the whole month — eleven days into October, spending is measured
 * against eleven days. That is what makes the projection mean anything.
 */
final readonly class SpendingPace
{
    public function __construct(
        public string $spentThisMonth,
        public int $operationsThisMonth,
        /** Spending so far divided by the days so far. */
        public string $dailyAverage,
        /** This year's spending divided by the months so far. */
        public string $monthlyAverage,
        /** What a single payment costs on average. */
        public string $averageTransaction,
        /** The daily average carried across every day of the month. */
        public string $projectedMonthTotal,
        public int $daysElapsed,
        public int $daysInMonth,
        public int $daysRemaining,
        /** The company-wide monthly ceiling, when one is set. */
        public ?string $monthlyCeiling,
        /** What is left of that ceiling today, never below zero. */
        public ?string $remainingAllowance,
        /** How far past the ceiling this month is heading, if it is. */
        public ?string $projectedOverspend,
    ) {}

    /**
     * Whether the month is on course to stay inside the ceiling.
     *
     * With no ceiling set there is nothing to be off course from.
     */
    public function onTrack(): bool
    {
        return $this->projectedOverspend === null || Money::isZero($this->projectedOverspend);
    }

    public function hasCeiling(): bool
    {
        return $this->monthlyCeiling !== null;
    }

    /**
     * Share of the month already gone, for a progress bar.
     */
    public function monthProgress(): float
    {
        return $this->daysInMonth === 0
            ? 0.0
            : round($this->daysElapsed / $this->daysInMonth * 100, 2);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'spent_this_month' => $this->spentThisMonth,
            'operations_this_month' => $this->operationsThisMonth,
            'daily_average' => $this->dailyAverage,
            'monthly_average' => $this->monthlyAverage,
            'average_transaction' => $this->averageTransaction,
            'projected_month_total' => $this->projectedMonthTotal,
            'days_elapsed' => $this->daysElapsed,
            'days_in_month' => $this->daysInMonth,
            'days_remaining' => $this->daysRemaining,
            'monthly_ceiling' => $this->monthlyCeiling,
            'remaining_allowance' => $this->remainingAllowance,
            'projected_overspend' => $this->projectedOverspend,
            'on_track' => $this->onTrack(),
            'month_progress' => $this->monthProgress(),
        ];
    }
}
