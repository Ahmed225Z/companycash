<?php

namespace App\Exports\Sheets;

use App\Domain\Expenses\DTOs\BeneficiaryTotal;
use App\Domain\Expenses\DTOs\BreakdownSlice;
use App\Domain\Expenses\DTOs\CategoryTotal;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\SeriesPoint;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Exports\Column;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\Concerns\WritesTotals;
use App\Reports\Grouping;
use App\Support\Money;

/**
 * One period, grouped one way, with a row per group.
 *
 * This is the one piece of code that groups a period and totals it, and
 * the groupings behind it are readings the analytics already has, so
 * the monthly report and the trend chart cannot disagree about
 * what March cost. Nothing is recalculated on the way through: the
 * amounts are the analytics' own, down to the share (D-067).
 *
 * The columns follow the grouping rather than being fixed. A grouping
 * that can say how many expenses are behind each row carries that column
 * and one that cannot does not — see Grouping::counts() — and the
 * beneficiaries carry the date they were last paid, because "who took
 * what" and "when did they last take it" are one question.
 *
 * The footer is the period's own total and not the sum of the column
 * (see WritesTotals), and here that is load-bearing rather than careful:
 * the beneficiaries are only the expenses that named one, so the rows are
 * meant to come to less than the period. A reader seeing the difference
 * is reading something true.
 */
final readonly class GroupedSheet implements SheetBuilder
{
    use WritesTotals;

    /**
     * How many beneficiaries a report lists.
     *
     * The analytics asks for a bound and the dashboard's widget wants
     * ten; a report wants all of them, and this is "all of them" written
     * as a number because the query takes a number. A company with more
     * than a thousand named beneficiaries in one period has outgrown the
     * report before it has outgrown the bound.
     */
    private const BENEFICIARIES = 1000;

    public function __construct(public DateRange $range, public Grouping $by) {}

    public function rowCount(): int
    {
        return count($this->groups());
    }

    public function sheet(): Sheet
    {
        $analytics = app(AnalyticsService::class);
        $columns = $this->columns();

        $rows = array_map(fn (array $group) => $this->cells($group, $columns), $this->groups());

        return new Sheet(
            dataset: Dataset::Report,
            name: $this->by->label(),
            fileName: Dataset::Report->stem($this->by->value.'-'.$this->range->key()),
            columns: $columns,
            rows: $rows,
            totals: $this->periodRow($columns, [
                'operations' => $analytics->count($this->range),
                'total' => $analytics->sum($this->range),
            ]),
        );
    }

    /**
     * Every group in this period, biggest first — or in order, where the
     * groups are months and years and the order is the point.
     *
     * @return list<array<string, mixed>>
     */
    private function groups(): array
    {
        return match ($this->by) {
            Grouping::Category => $this->categories(),
            Grouping::Department => $this->departments(),
            Grouping::Month => $this->months(),
            Grouping::Year => $this->years(),
            Grouping::Account => $this->accounts(),
            Grouping::Beneficiary => $this->beneficiaries(),
        };
    }

    /**
     * The top level of the tree, and only the top level: a list mixing a
     * parent with its own children would hold the same money twice.
     *
     * @return list<array<string, mixed>>
     */
    private function categories(): array
    {
        return app(AnalyticsService::class)->categories()
            ->totals($this->range, depth: 0)
            ->filter(fn (CategoryTotal $total) => Money::isPositive($total->value))
            ->map(fn (CategoryTotal $total) => $this->group(
                label: $total->name,
                value: $total->value,
                count: $total->count,
                share: $total->share,
            ))
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function months(): array
    {
        $series = app(AnalyticsService::class)->monthlySeries($this->range);

        // A month nothing was spent in stays in the list. Across a dozen
        // rows a gap is a reading of its own, which is not true of the
        // hundred categories that spent nothing.
        return array_map(fn (SeriesPoint $point) => $this->group(
            label: $point->label,
            value: $point->value,
            share: Money::percentOf($point->value, $series->total),
        ), $series->points);
    }

    /**
     * The months of the period, gathered into their years.
     *
     * Read from the monthly series rather than from a query of its own,
     * so a year is the sum of the months this system would show for it
     * and cannot come out as anything else.
     *
     * @return list<array<string, mixed>>
     */
    private function years(): array
    {
        $series = app(AnalyticsService::class)->monthlySeries($this->range);
        $years = [];

        foreach ($series->points as $point) {
            // The key a monthly point carries is `Y-m`.
            $years[substr($point->key, 0, 4)][] = $point->value;
        }

        $rows = [];

        foreach ($years as $year => $values) {
            $total = Money::sum($values);

            $rows[] = $this->group(
                label: (string) $year,
                value: $total,
                share: Money::percentOf($total, $series->total),
            );
        }

        return $rows;
    }

    /**
     * One row per team that spent anything in the period.
     *
     * Unlike the beneficiaries below, these rows come to the period's
     * own total: every expense carries a department, which is what P12.3
     * put in the schema rather than left to whoever filled the form.
     *
     * @return list<array<string, mixed>>
     */
    private function departments(): array
    {
        return app(AnalyticsService::class)->patterns()
            ->departments($this->range)
            ->slices
            ->map(fn (BreakdownSlice $slice) => $this->group(
                label: $slice->label,
                value: $slice->value,
                count: $slice->count,
                share: $slice->share,
            ))
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function accounts(): array
    {
        return app(AnalyticsService::class)->patterns()
            ->accounts($this->range)
            ->slices
            ->map(fn (BreakdownSlice $slice) => $this->group(
                label: $slice->label,
                value: $slice->value,
                count: $slice->count,
                share: $slice->share,
            ))
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function beneficiaries(): array
    {
        return app(AnalyticsService::class)->categories()
            ->beneficiaries($this->range, self::BENEFICIARIES)
            ->map(fn (BeneficiaryTotal $total) => $this->group(
                label: $total->name,
                value: $total->value,
                count: $total->count,
                share: $total->share,
                last: $total->lastSpentAt,
            ))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function group(
        string $label,
        string $value,
        ?int $count = null,
        ?float $share = null,
        ?string $last = null,
    ): array {
        return [
            'group' => $label,
            'operations' => $count,
            'total' => $value,
            'share' => $share === null ? null : round($share, 1),
            'last_payment' => $last,
        ];
    }

    /**
     * One group as a row, in the order its own columns are in.
     *
     * @param  array<string, mixed>  $group
     * @param  list<Column>  $columns
     * @return list<string|int|float|null>
     */
    private function cells(array $group, array $columns): array
    {
        return array_map(fn (Column $column) => $group[$column->key] ?? null, $columns);
    }

    /**
     * @return list<Column>
     */
    private function columns(): array
    {
        $columns = [Column::text('group', $this->by->label())];

        if ($this->by->counts()) {
            $columns[] = Column::number('operations', __('exports.columns.operations'));
        }

        $columns[] = Column::money('total', __('common.labels.total'));
        $columns[] = Column::percent('share', __('common.labels.percent'));

        if ($this->by === Grouping::Beneficiary) {
            $columns[] = Column::date('last_payment', __('reports.columns.last_payment'));
        }

        return $columns;
    }
}
