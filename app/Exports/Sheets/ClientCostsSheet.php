<?php

namespace App\Exports\Sheets;

use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Income\Services\IncomeAnalytics;
use App\Exports\Column;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\Concerns\WritesTotals;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * "Client costs — for reading only" (§3-4, §10): each kind of cost, and
 * under it the clients it was spent on.
 *
 * A kind's own row holds what its clients' rows add up to, so the footer
 * is the period's total and not the sum of the column (see WritesTotals).
 */
final readonly class ClientCostsSheet implements SheetBuilder
{
    use WritesTotals;

    public function __construct(public DateRange $range) {}

    public function rowCount(): int
    {
        $rows = app(IncomeAnalytics::class)->clientCosts($this->range);

        return $rows->count() + $rows->unique('type_id')->count();
    }

    public function sheet(): Sheet
    {
        $costs = app(IncomeAnalytics::class)->clientCosts($this->range);
        $columns = $this->columns();
        $rows = [];

        $types = DirectCostType::query()->findMany($costs->pluck('type_id')->unique())->keyBy('id');
        $clients = Client::query()->whereIn('id', $costs->pluck('client_id')->unique())->pluck('name', 'id');

        $groups = $costs->groupBy('type_id')
            ->sort(fn (Collection $a, Collection $b) => Money::compare($this->sum($b), $this->sum($a)));

        foreach ($groups as $type => $lines) {
            $name = (string) $types->get($type)?->name;

            $rows[] = [$name, __('reports.client_costs.all'), $lines->sum('lines'), $this->sum($lines)];

            foreach ($lines->sort(fn (object $a, object $b) => Money::compare($b->total, $a->total)) as $line) {
                $rows[] = [$name, (string) $clients->get($line->client_id), $line->lines, $line->total];
            }
        }

        return new Sheet(
            dataset: Dataset::ClientCosts,
            name: Dataset::ClientCosts->label(),
            fileName: Dataset::ClientCosts->stem($this->range->key()),
            columns: $columns,
            rows: $rows,
            totals: $this->periodRow($columns, [
                'operations' => $costs->sum('lines'),
                'total' => $this->sum($costs),
            ]),
        );
    }

    /**
     * @param  Collection<int, object>  $lines
     */
    private function sum(Collection $lines): string
    {
        return Money::sum($lines->pluck('total'));
    }

    /**
     * @return list<Column>
     */
    private function columns(): array
    {
        return [
            Column::text('cost_type', __('reports.columns.cost_type')),
            Column::text('client', __('reports.columns.client')),
            Column::number('operations', __('exports.columns.operations')),
            Column::money('total', __('common.labels.total')),
        ];
    }
}
