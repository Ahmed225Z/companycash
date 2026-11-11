<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\DatePreset;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\ReportSheet;
use App\Livewire\Concerns\ExportsData;
use App\Livewire\Concerns\PrintsReport;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The one period the whole dashboard is read over.
 *
 * Two things make this work, and both are about ownership.
 *
 * The first: this component — and only this component — writes the period
 * into the query string. Every widget reads it, none of them owns it, so
 * there is never a second `#[Url]` on the same key arguing about what the
 * address bar should say. A dashboard narrowed to last month is a link
 * somebody can send, and it opens showing exactly what the sender saw.
 *
 * The second: changing it announces rather than reloads. The chips update
 * the URL through Livewire's own history handling and dispatch
 * `period-changed`; every widget hears it, re-reads its own figures and
 * re-renders itself. Nothing navigates, so the page does not flash and
 * each widget pays for its own query and no one else's.
 *
 * What a period means is not decided here either: `DateRange::fromQuery()`
 * is the single reader of these three values, so a preset that is not on
 * offer, or a custom range with a date nobody can parse, is settled the
 * same way wherever it is asked about.
 */
class Period extends Component
{
    use ExportsData;
    use PrintsReport;

    /** What the widgets listen for. */
    public const EVENT = 'period-changed';

    #[Url(as: 'period', except: 'this_month')]
    public string $preset = 'this_month';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function mount(): void
    {
        $this->settle();
    }

    /**
     * Pick one of the chips.
     */
    public function choose(string $preset): void
    {
        $this->preset = $preset;

        // Leaving a custom range behind in the URL would make "this month"
        // and "this month, after I had typed two dates" different links.
        if ($preset !== DatePreset::Custom->value) {
            $this->from = '';
            $this->to = '';
        }

        $this->settle();
        $this->announce();
    }

    /**
     * Typing a date is choosing the custom chip, whichever was lit.
     */
    public function updatedFrom(): void
    {
        $this->typed();
    }

    public function updatedTo(): void
    {
        $this->typed();
    }

    /**
     * The period as it stands.
     */
    public function range(): DateRange
    {
        return DateRange::fromQuery($this->preset, $this->from, $this->to);
    }

    /**
     * The period as a file: every category and what it took.
     *
     * The export hangs off the filter rather than off one of the widgets
     * because the filter is what the whole dashboard is read over — and a
     * download button on each of the twelve widgets would be twelve
     * answers to one question.
     */
    protected function exportBuilder(): SheetBuilder
    {
        return new ReportSheet($this->range());
    }

    /**
     * The same period, as a document rather than a table.
     *
     * The printed report is built around the very sheet above it, so the
     * file somebody signs off and the file somebody reimports cannot
     * disagree about what the month cost (D-054).
     */
    protected function reportRange(): DateRange
    {
        return $this->range();
    }

    public function render(): View
    {
        $range = $this->range();

        return view('livewire.dashboard.period', [
            'presets' => DatePreset::filters(),
            'current' => $range->preset,
            'custom' => $range->preset === DatePreset::Custom,
        ]);
    }

    private function typed(): void
    {
        $this->preset = DatePreset::Custom->value;

        $this->settle();
        $this->announce();
    }

    /**
     * Make the three properties say what the resolved range says.
     *
     * Without this the chips could light up one period while the widgets
     * read another: ?period=nonsense falls back to this month, and the
     * filter has to agree with the fallback rather than keep showing the
     * nonsense it was handed.
     */
    private function settle(): void
    {
        $range = $this->range();

        $this->preset = $range->preset->value;

        if ($range->preset === DatePreset::Custom) {
            $this->from = $range->start?->toDateString() ?? '';
            $this->to = $range->end?->toDateString() ?? '';

            return;
        }

        $this->from = '';
        $this->to = '';
    }

    private function announce(): void
    {
        $this->dispatch(self::EVENT, preset: $this->preset, start: $this->from, end: $this->to);
    }
}
