<?php

namespace App\Exports\Sheets;

use App\Domain\Expenses\DTOs\CategoryTotal;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\LimitReport;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Domain\Expenses\Services\LimitChecker;
use App\Exports\CategoryNames;
use App\Exports\Column;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\Concerns\WritesTotals;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * The categories tree, flattened into rows.
 *
 * The tree on screen can be narrowed by name, by type, by activity and by
 * limit state, and those filters are decided in PHP against the whole
 * tree — so rather than rebuild that reasoning here, the screen hands
 * over the ids it found and this writes those rows. `null` means the
 * whole tree, which is what an unfiltered screen asks for.
 *
 * Every category keeps its own row whether it spent anything or not: a
 * category sitting at zero against a minimum limit is one of the more
 * interesting rows in the file.
 *
 * The footer is the period's own total rather than the sum of the column
 * (see WritesTotals): with rollup on, a parent's figure already contains
 * its children's, and adding the column up would double-count every
 * branch in the tree.
 */
final readonly class CategoriesSheet implements SheetBuilder
{
    use WritesTotals;

    /**
     * @param  list<int>|null  $only  the ids the screen's filters allow, or null for all
     */
    public function __construct(
        public DateRange $range,
        public bool $rollup = true,
        public ?array $only = null,
    ) {}

    public function rowCount(): int
    {
        return $this->only === null
            ? ExpenseCategory::query()->count()
            : count($this->only);
    }

    public function sheet(): Sheet
    {
        $names = CategoryNames::read(app(CategoryTreeService::class));
        $analytics = app(AnalyticsService::class);

        $totals = $analytics->categories()
            ->totals($this->range, rollup: $this->rollup)
            ->keyBy(fn (CategoryTotal $total) => $total->categoryId);

        /** @var Collection<int, LimitReport> $reports */
        $reports = app(LimitChecker::class)->checkAll();

        $rows = [];

        foreach ($names->categories as $category) {
            $id = $category->getKey();

            if ($this->only !== null && ! in_array($id, $this->only, true)) {
                continue;
            }

            $report = $reports->get($id);

            $rows[] = [
                (string) $category->code,
                $category->name,
                $names->parents($id),
                $category->type?->label() ?? '',
                $category->min_limit === null ? null : Money::of($category->min_limit),
                $category->max_limit === null ? null : Money::of($category->max_limit),
                $category->limit_period?->label() ?? '',
                $this->said($category->limit_includes_children),
                $this->said($category->is_active),
                $totals->get($id)?->value ?? Money::ZERO,
                $totals->get($id)?->count ?? 0,
                $report?->hasLimits() === true ? $report->status->label() : '',
            ];
        }

        return new Sheet(
            dataset: Dataset::Categories,
            name: Dataset::Categories->label(),
            fileName: Dataset::Categories->stem($this->range->key()),
            columns: $this->columns(),
            rows: $rows,
            totals: $this->periodRow($this->columns(), [
                'spent' => $analytics->sum($this->range),
                'operations' => $analytics->count($this->range),
            ]),
        );
    }

    /**
     * @return list<Column>
     */
    private function columns(): array
    {
        return [
            Column::text('code', __('categories.fields.code')),
            Column::text('name', __('exports.columns.name')),
            Column::text('parent', __('categories.fields.parent')),
            Column::text('type', __('categories.fields.type')),
            Column::money('min_limit', __('categories.fields.min_limit')),
            Column::money('max_limit', __('categories.fields.max_limit')),
            Column::text('limit_period', __('categories.fields.limit_period')),
            Column::text('includes_children', __('categories.fields.limit_includes_children')),
            Column::text('active', __('categories.fields.is_active')),
            Column::money('spent', __('exports.columns.spent')),
            Column::number('operations', __('exports.columns.operations')),
            Column::text('limit_status', __('common.labels.status')),
        ];
    }

    private function said(bool $value): string
    {
        return $value ? __('common.labels.yes') : __('common.labels.no');
    }
}
