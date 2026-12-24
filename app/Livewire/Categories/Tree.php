<?php

namespace App\Livewire\Categories;

use App\Domain\Expenses\Actions\MoveCategory;
use App\Domain\Expenses\Actions\ReorderCategories;
use App\Domain\Expenses\DTOs\CategoryTotal;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\LimitReport;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Enums\LimitStatus;
use App\Domain\Expenses\Exceptions\CategoryException;
use App\Domain\Expenses\Exceptions\TreeException;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Domain\Expenses\Services\LimitChecker;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\CategoriesSheet;
use App\Livewire\Concerns\ExportsData;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
 *
 * Rows can be dragged — to a new place in their own level, or onto another
 * row to join its branch. The browser contributes the gesture and nothing
 * else: which moves are legal is CategoryTreeService's to say, so a drop
 * is attempted rather than vetted, and a refusal arrives as the sentence
 * that service already writes for a reader. Every move is undoable for as
 * long as the strip above the table is on screen.
 */
class Tree extends Component
{
    use ExportsData;

    public const ACTIVITY_ALL = 'all';

    public const ACTIVITY_ACTIVE = 'active';

    public const ACTIVITY_INACTIVE = 'inactive';

    /**
     * What a dragged row's landing place means: above the row it was
     * dropped on, below it, or inside it as a child.
     */
    public const BEFORE = 'before';

    public const AFTER = 'after';

    public const INSIDE = 'inside';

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

    /**
     * The last move, kept so it can be taken back: which category went
     * where, the parent it came from, and the order its old level was in
     * before it left.
     *
     * @var array{category: int, parent: int|null, order: list<int>}|null
     */
    public ?array $lastMove = null;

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
     * A row was dragged onto another one.
     *
     * The browser reports the two rows and which third of the target it
     * was dropped on; everything that follows from that is decided here.
     * A drop on the middle of a row means "put it inside this one", so the
     * target becomes the parent; a drop on either edge means "put it next
     * to this one", so the target's parent is the destination and the
     * target's own position says where in the row of siblings.
     *
     * Nothing is judged in the browser. Whether a move is allowed is the
     * tree's business, and it answers with a sentence — see relocate().
     */
    #[On('category-dropped')]
    public function dropped(int $category, int $target, string $position): void
    {
        if (! in_array($position, [self::BEFORE, self::AFTER, self::INSIDE], true)) {
            return;
        }

        $dragged = ExpenseCategory::find($category);
        $onto = ExpenseCategory::find($target);

        if ($dragged === null || $onto === null || $dragged->is($onto)) {
            return;
        }

        if ($position === self::INSIDE) {
            // Appended, because a drop on a row says which branch to join
            // and nothing about where in it.
            $this->relocate($dragged, $onto, PHP_INT_MAX);

            return;
        }

        $parent = $onto->parent;

        // The index is read off the level with the dragged row taken out of
        // it, which is the list relocate() splices into.
        $siblings = $this->siblingIds($parent?->getKey(), without: $dragged->getKey());
        $at = array_search($onto->getKey(), $siblings, true);

        if ($at === false) {
            return;
        }

        $this->relocate($dragged, $parent, $position === self::AFTER ? $at + 1 : $at);
    }

    /**
     * Move a category one step up or down among its siblings.
     *
     * The keyboard's way in to what the mouse does by dragging: native
     * drag and drop cannot be driven from a keyboard at all, so the same
     * two moves sit in each row's menu.
     */
    public function moveUp(int $category): void
    {
        $this->nudge($category, -1);
    }

    public function moveDown(int $category): void
    {
        $this->nudge($category, 1);
    }

    /**
     * Put the last move back.
     *
     * Both halves of it: the category returns to the parent it came from,
     * and the level it left goes back to the order it was read in. Putting
     * only the parent back would leave the row at the end of a level it
     * used to be in the middle of.
     */
    public function undoMove(): void
    {
        if ($this->lastMove === null) {
            return;
        }

        $category = ExpenseCategory::find($this->lastMove['category']);

        if ($category === null) {
            $this->lastMove = null;

            return;
        }

        $parent = $this->lastMove['parent'] === null
            ? null
            : ExpenseCategory::find($this->lastMove['parent']);

        // A sibling deleted since the move is not coming back with it.
        $alive = ExpenseCategory::query()->whereIn('id', $this->lastMove['order'])->pluck('id')->all();
        $order = array_values(array_filter(
            $this->lastMove['order'],
            fn (int $id) => in_array($id, $alive, true),
        ));

        try {
            DB::transaction(function () use ($category, $parent, $order): void {
                if ($category->parent_id !== $parent?->getKey()) {
                    app(MoveCategory::class)->handle($category, $parent);
                }

                app(ReorderCategories::class)->handle($order);
            });
        } catch (TreeException|CategoryException $exception) {
            $this->refuse($exception);

            return;
        }

        $this->lastMove = null;
        $this->reveal($category->getKey());

        // The strip that offered the undo is the thing that just went away,
        // so without this the screen would answer a click with nothing.
        $this->dispatch('toast', message: __('categories.messages.move_undone'), variant: 'success');
    }

    public function dismissUndo(): void
    {
        $this->lastMove = null;
    }

    /**
     * Put a category at a given place in a given level, and remember where
     * it was so the move can be taken back.
     *
     * Two writes in one transaction: MoveCategory for the parentage, which
     * is where the tree's rules live and the only thing that can refuse,
     * and ReorderCategories for the position within the level. Both are
     * actions rather than direct writes, so the derived columns and the
     * activity trail are kept by the same code that keeps them everywhere
     * else. A refusal reaches the reader as the tree's own sentence and
     * leaves the table exactly as it was — the transaction sees to that.
     *
     * @param  int  $index  where in the level it goes; past the end means last
     */
    private function relocate(ExpenseCategory $category, ?ExpenseCategory $parent, int $index): void
    {
        $undo = [
            'category' => $category->getKey(),
            'parent' => $category->parent_id,
            'order' => $this->siblingIds($category->parent_id),
        ];

        try {
            DB::transaction(function () use ($category, $parent, $index): void {
                if ($category->parent_id !== $parent?->getKey()) {
                    app(MoveCategory::class)->handle($category, $parent);
                }

                $siblings = $this->siblingIds($parent?->getKey(), without: $category->getKey());

                array_splice($siblings, min($index, count($siblings)), 0, [$category->getKey()]);

                app(ReorderCategories::class)->handle($siblings);
            });
        } catch (TreeException $exception) {
            $this->refuse($exception);

            return;
        }

        $this->lastMove = $undo;
        $this->reveal($category->getKey());
    }

    /**
     * Swap a category with the sibling above or below it.
     */
    private function nudge(int $category, int $step): void
    {
        $model = ExpenseCategory::find($category);

        if ($model === null) {
            return;
        }

        $siblings = $this->siblingIds($model->parent_id);
        $at = array_search($model->getKey(), $siblings, true);

        if ($at === false) {
            return;
        }

        $to = $at + $step;

        // Already first or last in its level: there is nowhere to go, and
        // nothing to say about it.
        if ($to < 0 || $to >= count($siblings)) {
            return;
        }

        $this->relocate($model, $model->parent, $to);
    }

    /**
     * One level of the tree, in the order it is read in.
     *
     * The same order the screen shows, because it comes from the same
     * scope the tree service builds with — a reorder computed against any
     * other order would move rows the reader never touched.
     *
     * @return list<int>
     */
    private function siblingIds(?int $parentId, ?int $without = null): array
    {
        return ExpenseCategory::query()
            ->where('parent_id', $parentId)
            ->when($without !== null, fn ($query) => $query->whereKeyNot($without))
            ->ordered()
            ->pluck('id')
            ->all();
    }

    /**
     * A move the tree will not have, in the tree's own words.
     *
     * The same sentence the form shows against its parent field — there is
     * one place that decides what a legal tree looks like, and one wording
     * for each way of getting it wrong.
     */
    private function refuse(TreeException|CategoryException $exception): void
    {
        $this->dispatch('toast', message: $exception->getMessage(), variant: 'danger');
    }

    /**
     * What to say about the last move, if there is still something to say.
     *
     * Read out of the collection the screen was drawn from rather than
     * fetched: the strip above the table costs no query of its own.
     *
     * @param  Collection<int, ExpenseCategory>  $categories
     * @return array{name: string, parent: string|null, reordered: bool}|null
     */
    private function undoNotice(Collection $categories): ?array
    {
        if ($this->lastMove === null) {
            return null;
        }

        $category = $categories->firstWhere('id', $this->lastMove['category']);

        if ($category === null) {
            return null;
        }

        $parent = $category->parent_id === null
            ? null
            : $categories->firstWhere('id', $category->parent_id);

        return [
            'name' => $category->name,
            'parent' => $parent?->name,
            // It never left its level, so the sentence is about order.
            'reordered' => $category->parent_id === $this->lastMove['parent'],
        ];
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

        $this->reveal($category);
    }

    /**
     * Open the way down to a category, so a row that moved can be seen
     * where it landed rather than behind a closed parent.
     */
    private function reveal(int $category): void
    {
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
            'undo' => $this->undoNotice($categories),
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

    /**
     * The tree as a file, narrowed the way the screen is.
     *
     * Which categories the filters allow is decided in PHP against the
     * whole tree rather than in SQL — the limit-state filter is a reading
     * of every category's spending, not a column — so the ids are worked
     * out here and the sheet writes those rows. An unfiltered screen
     * hands over nothing, which means the whole tree.
     */
    protected function exportBuilder(): SheetBuilder
    {
        if (! $this->filtering()) {
            return new CategoriesSheet($this->range(), $this->rollup);
        }

        $categories = app(CategoryTreeService::class)->flat();

        return new CategoriesSheet(
            $this->range(),
            $this->rollup,
            $this->matching($categories, app(LimitChecker::class)->checkAll()),
        );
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
