<?php

namespace App\Domain\Expenses\DTOs;

/**
 * The spending picture over time, as the dashboard opens with it.
 *
 * Read in one go so the top of the page is a single pass over the data
 * rather than ten separate questions.
 */
final readonly class TimeTotals
{
    public function __construct(
        public Metric $today,
        public Metric $yesterday,
        public Metric $thisWeek,
        public Metric $thisMonth,
        public Metric $thisYear,
        public Metric $allTime,
        public Series $lastThirtyDays,
        public Series $lastSixMonths,
        public Series $lastTwelveMonths,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'today' => $this->today->toArray(),
            'yesterday' => $this->yesterday->toArray(),
            'this_week' => $this->thisWeek->toArray(),
            'this_month' => $this->thisMonth->toArray(),
            'this_year' => $this->thisYear->toArray(),
            'all_time' => $this->allTime->toArray(),
            'last_30_days' => $this->lastThirtyDays->toArray(),
            'last_6_months' => $this->lastSixMonths->toArray(),
            'last_12_months' => $this->lastTwelveMonths->toArray(),
        ];
    }
}
