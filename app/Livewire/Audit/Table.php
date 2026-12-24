<?php

namespace App\Livewire\Audit;

use App\Domain\Access\Enums\Ability;
use App\Domain\Audit\Services\Trail;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\DatePreset;
use App\Support\Format;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The trail, read back: who changed what, when, and from which value to
 * which.
 *
 * Nothing on this screen can be edited, and that is the point of it — it
 * is the one place in the system that answers a question about the past
 * rather than about the present. Three filters, the ones §3-1 asks for:
 * whose doing, which module, and over what period. A fourth narrows it to
 * one kind of change, because a trail you cannot ask "what was deleted
 * this week" of is a list rather than a record.
 *
 * Every filter is in the query string, so a line somebody found can be
 * handed to somebody else as a link.
 *
 * It opens for whoever manages the accounts (row 9 of the matrix). That
 * is the manager and nobody else: the trail names people and records what
 * each of them did, so it belongs with the screen that decides who those
 * people are rather than with the figures.
 */
class Table extends Component
{
    use WithPagination;

    /** @var list<int> */
    public const PER_PAGE = [25, 50, 100];

    /**
     * Changing any of these puts the reader back on page one.
     *
     * @var list<string>
     */
    private const FILTERS = ['person', 'module', 'action', 'period', 'from', 'to', 'perPage'];

    /** The account whose doing this is, as its id. */
    #[Url(except: '')]
    public string $person = '';

    #[Url(except: '')]
    public string $module = '';

    #[Url(except: '')]
    public string $action = '';

    #[Url(except: 'this_month')]
    public string $period = DatePreset::ThisMonth->value;

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: 25)]
    public int $perPage = 25;

    public function mount(): void
    {
        $this->authorize(Ability::ManageUsers->value);
    }

    public function updated(string $property): void
    {
        if (in_array($property, self::FILTERS, true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->person = '';
        $this->module = '';
        $this->action = '';
        $this->period = DatePreset::ThisMonth->value;
        $this->from = '';
        $this->to = '';

        $this->resetPage();
    }

    public function render(Trail $trail): View
    {
        $range = $this->range();

        return view('livewire.audit.table', [
            'lines' => $this->lines($trail, $range),
            'people' => $trail->people(),
            'modules' => $this->moduleOptions($trail),
            'actions' => $this->actionOptions($trail),
            'periods' => $this->periodOptions(),
            'sizes' => array_combine(self::PER_PAGE, array_map(
                fn (int $size) => Format::number($size),
                self::PER_PAGE,
            )),
            'custom' => $this->period === DatePreset::Custom->value,
            'filtering' => $this->filtering(),
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, object>
     */
    private function lines(Trail $trail, DateRange $range): LengthAwarePaginator
    {
        return $trail->lines(
            user: $this->person === '' ? null : (int) $this->person,
            module: $this->module === '' ? null : $this->module,
            action: $this->action === '' ? null : $this->action,
            range: $range,
            perPage: in_array($this->perPage, self::PER_PAGE, true) ? $this->perPage : self::PER_PAGE[0],
        );
    }

    /**
     * The period being read, from the preset or from the two dates.
     *
     * The same reader the other screens use, so "this month" means the
     * same thing here as it does on the dashboard.
     */
    private function range(): DateRange
    {
        return DateRange::fromQuery($this->period, $this->from, $this->to);
    }

    /**
     * Whether anything is narrowing the trail down right now.
     *
     * The period is not counted: there is always one, and a screen that
     * says it is filtered the moment it opens says nothing at all.
     */
    private function filtering(): bool
    {
        return $this->person !== '' || $this->module !== '' || $this->action !== ''
            || $this->period !== DatePreset::ThisMonth->value;
    }

    /**
     * @return array<string, string>
     */
    private function moduleOptions(Trail $trail): array
    {
        $options = [];

        foreach ($trail->modules() as $module) {
            $options[$module] = __('audit.modules.'.$module);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function actionOptions(Trail $trail): array
    {
        $options = [];

        foreach ($trail::ACTIONS as $action) {
            $options[$action] = __('audit.actions.'.$action);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function periodOptions(): array
    {
        $options = [];

        foreach (DatePreset::filters() as $preset) {
            $options[$preset->value] = $preset->label();
        }

        return $options;
    }
}
