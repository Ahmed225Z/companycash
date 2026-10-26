<?php

namespace App\Livewire\Limits;

use App\Domain\Expenses\DTOs\CategoryLimitRow;
use App\Domain\Expenses\DTOs\LimitDigest;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Support\Format;
use App\Support\Money;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The warning that stays.
 *
 * An expense that takes a category past its ceiling is saved like any
 * other — that is the rule the whole system is judged on — and the
 * overspend is then reported here, for as long as it stands. So this is
 * not a toast: it is part of the page, it is still there after a reload,
 * and it says the figure rather than the fact. «Electricity is over its
 * limit — limit 10,000, spent 12,500, over by 2,500 (125%)».
 *
 * It reads the state rather than remembering an event, which is what
 * makes the warning keep up with the spending: a second expense against
 * the same category does not add a second warning, it changes the figure
 * in the one already on screen. Every save anywhere in the system
 * announces itself, and this component re-reads when it hears it.
 *
 * Three states, in the order they matter: over the maximum in red, close
 * to it in amber, and short of the minimum in blue — information rather
 * than a warning, and held back until the period is nearly over, because
 * a monthly minimum is unmet on the first of the month by definition.
 */
class Warnings extends Component
{
    /** How many categories a banner names before it starts counting them. */
    public const NAMED = 3;

    /**
     * How far into its period a limit has to be before an unmet minimum
     * is worth mentioning.
     */
    public const ENDING = 0.8;

    /**
     * Carry the red banner alone.
     *
     * The dashboard is where the three states are read together; the
     * screens somebody is working in carry the one that cannot wait,
     * because three banners stacked above a table push the work off the
     * screen. The other two are a click away on the limits page, and the
     * badges on the rows themselves stay either way.
     */
    public bool $exceededOnly = false;

    /**
     * Something was saved, somewhere.
     *
     * The body is empty because re-reading is the whole of the job: the
     * figures come from the database on every render, so a render is the
     * update.
     */
    #[On('expenses-changed')]
    #[On('categories-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics): View
    {
        $states = $analytics->categories()->limitStates();

        $banners = [$this->banner('exceeded', $states['exceeded'], 'danger', 'circle-alert')];

        if (! $this->exceededOnly) {
            $banners[] = $this->banner('near_max', $states['near_max'], 'warning', 'alert-triangle');
            $banners[] = $this->banner('under_min', $this->ending($states['under_min']), 'info', 'info');
        }

        return view('livewire.limits.warnings', [
            'banners' => array_values(array_filter($banners)),
        ]);
    }

    /**
     * One banner, or nothing when there is nothing to say.
     *
     * @return array<string, mixed>|null
     */
    private function banner(string $key, LimitDigest $digest, string $variant, string $icon): ?array
    {
        if ($digest->isEmpty()) {
            return null;
        }

        $more = max(0, $digest->count() - self::NAMED);

        return [
            'key' => $key,
            'variant' => $variant,
            'icon' => $icon,
            // The summary line: how many, and the figure that sums them.
            'title' => trans_choice('limits.banner.'.$key, $digest->count(), [
                'count' => Format::number($digest->count()),
                'total' => money($digest->total),
            ]),
            'lines' => $digest->rows
                ->take(self::NAMED)
                ->map(fn (CategoryLimitRow $row) => $this->sentence($key, $row))
                ->all(),
            'more' => $more === 0 ? null : trans_choice('limits.banner.more', $more, [
                'count' => Format::number($more),
            ]),
            // Only the red one: the other two are not about a save that
            // somebody might think was refused.
            'reassure' => $key === 'exceeded',
            // A dismissal is visual and is not remembered, so the overspend
            // comes back on the next read either way. The red banner still
            // cannot be dismissed — it is the one thing on the screen that
            // nobody should be able to put away.
            'dismissible' => $key !== 'exceeded',
        ];
    }

    /**
     * What is said about one category.
     *
     * The most important wording in the system, so it is written in one
     * place and read wherever a limit is reported.
     */
    private function sentence(string $key, CategoryLimitRow $row): string
    {
        $report = $row->report;

        return __('limits.warnings.'.$key, [
            'name' => $row->name,
            'spent' => money($report->spent),
            'max' => $report->max === null ? __('limits.no_limit') : money($report->max),
            'min' => $report->min === null ? __('limits.no_limit') : money($report->min),
            'over' => money($report->overAmount),
            'percent' => Format::number($report->percentUsed),
        ]);
    }

    /**
     * The unmet minimums whose period is nearly over.
     */
    private function ending(LimitDigest $digest): LimitDigest
    {
        $rows = $digest->rows
            ->filter(fn (CategoryLimitRow $row) => $row->report->periodEnding(self::ENDING))
            ->values();

        return new LimitDigest(
            rows: $rows,
            total: Money::sum($rows->map(fn (CategoryLimitRow $row) => $row->report->shortfall)),
        );
    }
}
