<?php

namespace App\Livewire\Categories;

use App\Domain\Expenses\DTOs\CategoryTotal;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\LimitReport;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Enums\LimitStatus;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Domain\Expenses\Services\LimitChecker;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The category tree: what the company files its spending under, and how
 * each branch is doing against its limits.
 *
 * Three facts are needed per row — what it spent, how many expenses that
 * was, and where it stands against its limit — and every one of them is
 * asked for in bulk before the first row is drawn. CategoryAnalytics sums
 * the whole tree in a handful of grouped queries and LimitChecker reports
 * on every limited category at once, so the number of queries behind this
 * screen is the same for forty categories as for four thousand. That is
 * the acceptance criterion for P6.1, and there is a test on it.
 *
 * The tree is rendered flat. Which rows are on screen is decided here
 * rather than by the browser: a row shows when it survives the filters and
 * every one of its ancestors is open. That keeps one answer to "what am I
 * looking at" — the alternative, <details> elements holding their own
 * state, disagrees with the server the moment a filter prunes the tree.
 */
class Tree extends Component
{
    public const ACTIVITY_ALL = 'all';

    public const ACTIVITY_ACTIVE = 'active';

    public const ACTIVITY_INACTIVE = 'inactive';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: self::ACTIVITY_ALL)]
    public string $activity = self::ACTIVITY_ALL;

    #[Url(except: 'this_month')]
    public string $period = 'this_month';

    /**
     * Cumulative totals — a category plus everything beneath it — or each
     * category's own spending alone.
     */
    #[Url(except: true)]
    public bool $rollup = true;

    /**
     * The branches the reader has opened.
     *
     * @var list<int>
     */
    public array $open = [];

    public function mount(): void
    {
        // The roots start open: a tree that opens on nothing tells the
        // reader less than the list it replaced.
        $this->open = ExpenseCategory::query()->roots()->pluck('id')->all();
    }

    public function toggle(int $category): void
    {
        $this->open = in_array($category, $this->open, true)
            ? array_values(array_diff($this->open, [$category]))
            : [...$this->open, $category];
    }

    public function expandAll(CategoryTreeService $tree): void
    {
        $this->open = $tree->flat()->pluck('id')->all();
    }

    public function collapseAll(): void
    {
        $this->open = [];
    }

    /**
     * Something was added, edited or deleted.
     *
     * Re-rendering is most of the answer; the rest is making sure the row
     * that changed can be seen. A category saved three levels down behind
     * two closed parents would otherwise look like nothing happened.
     */
    #[On('categories-changed')]
    public function categoriesChanged(?int $category = null): void
    {
        if ($category === null) {
            return;
        }

        $saved = ExpenseCategory::find($category);

        if ($saved !== null) {
            $this->open = array_values(array_unique([...$this->open, ...$saved->ancestorIds()]));
        }
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->type = '';
        $this->status = '';
        $this->activity = self::ACTIVITY_ALL;
    }

    /**
     * Whether anything is narrowing the tree down right now.
     */
    public function filtering(): bool
    {
        return trim($this->search) !== ''
            || $this->type !== ''
            || $this->status !== ''
            || $this->activity !== self::ACTIVITY_ALL;
    }

    public function render(
        CategoryTreeService $tree,
        LimitChecker $limits,
        AnalyticsService $analytics,
    ): View {
        $categories = $tree->flat();

        /** @var Collection<int, LimitReport> $reports */
        $reports = $limits->checkAll();

        $totals = $analytics->categories()
            ->totals($this->range(), rollup: $this->rollup)
            ->keyBy(fn (CategoryTotal $total) => $total->categoryId);

        $filtering = $this->filtering();
        $matched = $this->matching($categories, $reports);

        // A match deep in the tree is no use behind a closed parent, so a
        // filter opens the way to everything it found. While it is on, the
        // reader's own open branches still stand.
        $ancestors = $filtering ? $this->ancestorsOf($categories, $matched) : [];

        $shown = $filtering
            ? array_values(array_unique([...$matched, ...$ancestors]))
            : $categories->pluck('id')->all();

        $open = $filtering
            ? array_values(array_unique([...$this->open, ...$ancestors]))
            : $this->open;

        $parents = $categories->pluck('parent_id')->filter()->unique()->flip();

        $rows = [];

        foreach ($categories as $category) {
            $id = $category->getKey();

            if (! in_array($id, $shown, true)) {
                continue;
            }

            foreach ($category->ancestorIds() as $ancestor) {
                if (! in_array($ancestor, $open, true)) {
                    continue 2;
                }
            }

            $rows[] = [
                'category' => $category,
                'branch' => $parents->has($id),
                'expanded' => in_array($id, $open, true),
                'total' => $totals->get($id)?->value ?? Money::ZERO,
                'count' => $totals->get($id)?->count ?? 0,
                'report' => $reports->get($id),
            ];
        }

        return view('livewire.categories.tree', [
            'rows' => $rows,
            'rangeLabel' => $this->preset()->label(),
            // An empty table and a filter that found nothing are different
            // things to say, so the view is told which one this is.
            'anyCategories' => $categories->isNotEmpty(),
            'filtering' => $filtering,
            'types' => ExpenseType::options(),
            'statuses' => collect(LimitStatus::cases())
                ->mapWithKeys(fn (LimitStatus $case) => [$case->value => $case->label()])
                ->all(),
            'activities' => [
                self::ACTIVITY_ACTIVE => __('common.labels.active'),
                self::ACTIVITY_INACTIVE => __('common.labels.inactive'),
            ],
            'periods' => collect(DatePreset::filters())
                ->reject(fn (DatePreset $preset) => $preset === DatePreset::Custom)
                ->mapWithKeys(fn (DatePreset $preset) => [$preset->value => $preset->label()])
                ->all(),
        ]);
    }

    private function preset(): DatePreset
    {
        return DatePreset::tryFrom($this->period) ?? DatePreset::ThisMonth;
    }

    private function range(): DateRange
    {
        return $this->preset()->range();
    }

    /**
     * The categories that answer to every filter in force.
     *
     * @param  Collection<int, ExpenseCategory>  $categories
     * @param  Collection<int, LimitReport>  $reports
     * @return list<int>
     */
    private function matching(Collection $categories, Collection $reports): array
    {
        $search = Str::lower(trim($this->search));

        return $categories
            ->filter(function (ExpenseCategory $category) use ($search, $reports): bool {
                if ($search !== '' && ! $this->named($category, $search)) {
                    return false;
                }

                if ($this->type !== '' && $category->type?->value !== $this->type) {
                    return false;
                }

                if ($this->activity === self::ACTIVITY_ACTIVE && ! $category->is_active) {
                    return false;
                }

                if ($this->activity === self::ACTIVITY_INACTIVE && $category->is_active) {
                    return false;
                }

                if ($this->status !== '') {
                    return $reports->get($category->getKey())?->status->value === $this->status;
                }

                return true;
            })
            ->pluck('id')
            ->all();
    }

    /**
     * Searched by either name or by accounting code — somebody who knows a
     * category as 5120 should not have to remember what it is called.
     */
    private function named(ExpenseCategory $category, string $needle): bool
    {
        foreach ([$category->name_ar, $category->name_en, $category->code] as $field) {
            if ($field !== null && str_contains(Str::lower($field), $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The branches that lead down to the matches — a result with its
     * parents cut away is a result out of context.
     *
     * Read off the path each category already carries, out of the
     * collection already in hand: no walk up the tree, and no query.
     *
     * @param  Collection<int, ExpenseCategory>  $categories
     * @param  list<int>  $matched
     * @return list<int>
     */
    private function ancestorsOf(Collection $categories, array $matched): array
    {
        return $categories
            ->whereIn('id', $matched)
            ->flatMap(fn (ExpenseCategory $category) => $category->ancestorIds())
            ->unique()
            ->values()
            ->all();
    }
}
