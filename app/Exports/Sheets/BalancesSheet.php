<?php

namespace App\Exports\Sheets;

use App\Domain\Treasury\Services\AccountBalances;
use App\Exports\Column;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\Concerns\WritesTotals;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * What is in the safe, in each bank and in each wallet, on a day (§10).
 *
 * The day is the end of the chosen period. Where the period starts is
 * not asked: a balance is everything that ever moved up to that day.
 */
final readonly class BalancesSheet implements SheetBuilder
{
    use WritesTotals;

    public function __construct(public ?Carbon $day = null) {}

    public function rowCount(): int
    {
        return count(app(AccountBalances::class)->on($this->day));
    }

    public function sheet(): Sheet
    {
        $balances = app(AccountBalances::class)->on($this->day);
        $columns = $this->columns();

        return new Sheet(
            dataset: Dataset::Balances,
            name: Dataset::Balances->label(),
            fileName: Dataset::Balances->stem(($this->day ?? today())->toDateString()),
            columns: $columns,
            rows: array_map(fn (array $row) => [
                $row['account']->name,
                $row['account']->type->label(),
                $row['in'],
                $row['out'],
                $row['costs'],
                $row['capital'],
                $row['balance'],
            ], $balances),
            totals: $this->sumRow($columns, count($balances), [
                'in' => Money::sum(array_column($balances, 'in')),
                'out' => Money::sum(array_column($balances, 'out')),
                'costs' => Money::sum(array_column($balances, 'costs')),
                'capital' => Money::sum(array_column($balances, 'capital')),
                'balance' => Money::sum(array_column($balances, 'balance')),
            ]),
        );
    }

    /**
     * @return list<Column>
     */
    private function columns(): array
    {
        return [
            Column::text('account', __('accounts.columns.account')),
            Column::text('type', __('accounts.fields.type')),
            Column::money('in', __('reports.columns.in')),
            Column::money('out', __('reports.columns.out')),
            Column::money('costs', __('reports.columns.direct_costs')),
            Column::money('capital', __('reports.columns.capital')),
            Column::money('balance', __('reports.columns.balance')),
        ];
    }
}
