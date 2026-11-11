<?php

namespace App\Livewire\Limits;

use App\Domain\Expenses\DTOs\CategoryLimitRow;
use App\Domain\Expenses\DTOs\LimitDigest;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\LimitsSheet;
use App\Livewire\Concerns\ExportsData;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The limits page: every category that is over its maximum, close to it,
 * or short of its minimum — with the total overspend at the head of the
 * first list.
 *
 * The long form of what the banners say in a sentence. A banner names
 * three categories and counts the rest; this names all of them, with the
 * figures each one is measured by and the bar that shows the ratio at a
 * glance.
 *
 * Three sections of the same shape, so the difference between them is
 * data rather than three blocks of near-identical markup: which limit a
 * section is measured against, and which figure is the one worth reading
 * first.
 *
 * Opened from the sidebar it is about all three states. Opened from a
 * banner it is about one: the banner says how many categories and by how
 * much, and "view details" is the question "which ones" — so the link
 * carries the state and the page answers that question alone (D-040).
 */
class Overview extends Component
{
    use ExportsData;

    /**
     * The states the page can be narrowed to, in the order they matter.
     *
     * @var list<string>
     */
    public const STATES = ['exceeded', 'near_max', 'under_min'];

    /**
     * Which state the page was opened on, when it was opened from a
     * banner rather than from the sidebar.
     */
    #[Url(except: '')]
    public string $state = '';

    #[On('expenses-changed')]
    #[On('categories-changed')]
    public function reread(): void
    {
        //
    }

    public function render(AnalyticsService $analytics): View
    {
        $states = $analytics->categories()->limitStates();

        $sections = [
            $this->section('exceeded', $states['exceeded'], 'circle-alert', 'max', 'over_amount'),
            $this->section('near_max', $states['near_max'], 'alert-triangle', 'max', 'remaining'),
            $this->section('under_min', $states['under_min'], 'info', 'min', 'shortfall'),
        ];

        $only = $this->narrowedTo();

        return view('livewire.limits.overview', [
            'sections' => $only === null
                ? $sections
                : array_values(array_filter($sections, fn (array $section) => $section['key'] === $only)),
            'narrowed' => $only !== null,
        ]);
    }

    /**
     * The page as a file, narrowed the same way the page is.
     *
     * Opened from a banner the page is about one state, and the file it
     * hands over holds that state and not the other two — the same
     * reasoning as D-040, carried into the export.
     */
    protected function exportBuilder(): SheetBuilder
    {
        return new LimitsSheet($this->narrowedTo());
    }

    /**
     * The one state the page is narrowed to, or null for all three.
     *
     * The value arrives from the query string, so it is checked against
     * the closed list where it is used rather than trusted (D-021): a
     * ?state nobody wrote a section for is not a state, and the page
     * falls back to the whole list instead of to an empty screen.
     */
    private function narrowedTo(): ?string
    {
        return in_array($this->state, self::STATES, true) ? $this->state : null;
    }

    /**
     * One section of the page.
     *
     * @param  string  $limit  which of the category's two limits this section is about
     * @param  string  $figure  the field whose column heads the section
     * @return array<string, mixed>
     */
    private function section(
        string $key,
        LimitDigest $digest,
        string $icon,
        string $limit,
        string $figure,
    ): array {
        return [
            'key' => $key,
            'icon' => $icon,
            'limit' => $limit,
            'figure' => $figure,
            'summary' => $digest->isEmpty() ? null : trans_choice('limits.banner.'.$key, $digest->count(), [
                'count' => Format::number($digest->count()),
                'total' => money($digest->total),
            ]),
            'rows' => $digest->rows->map(fn (CategoryLimitRow $row) => [
                'id' => $row->categoryId,
                'name' => $row->name,
                'report' => $row->report,
                'limit' => $limit === 'min' ? $row->report->min : $row->report->max,
                'figure' => match ($figure) {
                    'over_amount' => $row->report->overAmount,
                    'remaining' => $row->report->remaining,
                    default => $row->report->shortfall,
                },
            ])->all(),
        ];
    }
}
