<?php

namespace App\Reports;

use App\Domain\Capital\Enums\CapitalType;
use App\Domain\Capital\Models\CapitalMovement;
use App\Domain\Capital\Services\NetPosition;
use App\Domain\Payroll\Services\Advances;
use App\Domain\Payroll\Services\Commissions;
use App\Domain\Receivables\Services\ReceivableLedger;
use App\Domain\Reporting\Services\ClientReadings;
use App\Domain\Reporting\Services\DepartmentProfit;
use App\Domain\Reporting\Services\StaffReadings;
use App\Domain\Reporting\Services\YearlyTrend;
use App\Exports\Column;
use App\Exports\Sheets\DecisionSheet;
use App\Support\Format;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;

/**
 * The reports of §10 as columns and rows.
 *
 * Nothing is worked out here: each one asks the service that knows, and
 * lays the answer out in the order it is read in.
 *
 * @phpstan-type Laid array{columns: list<Column>, rows: list<list<string|int|float|null>>, totals: array<string, string|int|float|null>}
 */
final class DecisionReports
{
    public function __construct(
        private readonly NetPosition $position,
        private readonly ReceivableLedger $receivables,
        private readonly Commissions $commissions,
        private readonly DepartmentProfit $departments,
        private readonly ClientReadings $clients,
        private readonly StaffReadings $staff,
        private readonly YearlyTrend $trend,
    ) {}

    /**
     * @return Laid
     */
    public function read(DecisionSheet $sheet): array
    {
        return match ($sheet->report) {
            ReportType::NetPosition => $this->netPosition($sheet),
            ReportType::Assets => $this->assets($sheet),
            ReportType::Aging => $this->aging(),
            ReportType::BadDebts => $this->badDebts($sheet),
            ReportType::Advances => $this->advances(),
            ReportType::Commissions => $this->commissions($sheet),
            ReportType::Departments => $this->departments($sheet),
            ReportType::Clients => $this->clients($sheet),
            ReportType::Sources => $this->sources($sheet),
            ReportType::Sales => $this->sales($sheet),
            ReportType::Turnover => $this->turnover($sheet),
            ReportType::Trend => $this->trend(),
            ReportType::ServiceYears => $this->serviceYears(),
            default => throw new \LogicException("{$sheet->report->value} has a sheet of its own."),
        };
    }

    /**
     * §8's sum, a line for each part of it.
     *
     * @return Laid
     */
    private function netPosition(DecisionSheet $sheet): array
    {
        $figures = $this->position->on($sheet->range->end);
        $line = fn (string $key, string $sum) => [__('reports.net_position.'.$key), $sum];

        return [
            'columns' => [self::text('item'), self::money('amount')],
            'rows' => [
                $line('deposits', $figures['deposits']),
                $line('profit', $figures['profit']),
                $line('withdrawals', Money::subtract(0, $figures['withdrawals'])),
                $line('position', $figures['position']),
                // For reading beside the sum: none of these is in it.
                $line('purchases', $figures['purchases']),
                $line('sales', $figures['sales']),
                $line('funded', $figures['funded']),
            ],
            'totals' => [],
        ];
    }

    /** @return Laid */
    private function assets(DecisionSheet $sheet): array
    {
        $range = $sheet->range;
        $movements = CapitalMovement::query()
            ->whereIn('type', [CapitalType::Purchase->value, CapitalType::Sale->value])
            ->when($range->start !== null, fn (Builder $query) => $query->whereDate('moved_at', '>=', $range->start->toDateString()))
            ->when($range->end !== null, fn (Builder $query) => $query->whereDate('moved_at', '<=', $range->end->toDateString()))
            ->with('department')
            ->orderBy('moved_at')
            ->get();

        $rows = $movements->map(function (CapitalMovement $movement) {
            $bought = $movement->type === CapitalType::Purchase;

            return [
                $movement->moved_at->toDateString(),
                $movement->description,
                $movement->department?->name,
                $bought ? $movement->amount_egp : null,
                $bought ? null : $movement->amount_egp,
            ];
        })->all();

        return [
            'columns' => [self::date('date'), self::text('description'), self::text('department'), self::money('purchase'), self::money('sale')],
            'rows' => $rows,
            'totals' => [
                'purchase' => Money::sum(array_column($rows, 3)),
                'sale' => Money::sum(array_column($rows, 4)),
            ],
        ];
    }

    /** @return Laid */
    private function aging(): array
    {
        $rows = array_values($this->receivables->aging());
        $ages = ['not_due', ...ReceivableLedger::AGES, 'total'];

        return [
            'columns' => [self::text('client'), ...array_map(fn (string $age) => self::money($age), $ages)],
            'rows' => array_map(fn (array $row) => array_values($row), $rows),
            'totals' => array_combine($ages, array_map(fn (string $age) => Money::sum(array_column($rows, $age)), $ages)),
        ];
    }

    /** @return Laid */
    private function badDebts(DecisionSheet $sheet): array
    {
        $rows = $this->receivables->badDebts($sheet->range);

        return [
            'columns' => [self::text('year'), self::text('client'), self::text('description'), self::money('amount')],
            'rows' => array_map(fn (array $row) => [Format::digits($row['year']), $row['client'], $row['description'], $row['amount']], $rows),
            'totals' => ['amount' => Money::sum(array_column($rows, 'amount'))],
        ];
    }

    /** @return Laid */
    private function advances(): array
    {
        $rows = Advances::balances();
        $sums = ['given', 'settled', 'balance'];

        return [
            'columns' => [self::text('employee'), ...array_map(fn (string $sum) => self::money($sum), $sums)],
            'rows' => array_map(array_values(...), $rows),
            'totals' => array_combine($sums, array_map(fn (string $key) => Money::sum(array_column($rows, $key)), $sums)),
        ];
    }

    /** @return Laid */
    private function commissions(DecisionSheet $sheet): array
    {
        ['people' => $people, 'unlinked' => $unlinked] = $this->commissions->in($sheet->range);

        return [
            'columns' => [self::text('employee'), self::number('collections'), self::money('net_income'), self::money('commission'), self::text('remark')],
            'rows' => [
                ...array_values(array_map(fn (array $row) => [
                    $row['employee']->name, $row['count'], $row['net'], $row['commission'], null,
                ], $people)),
                // Written out and not left at zero (D-078).
                ...array_values(array_map(fn (array $row) => [
                    $row['name'], $row['count'], $row['net'], null, __('reports.commissions.unlinked'),
                ], $unlinked)),
            ],
            'totals' => ['commission' => Money::sum(array_column($people, 'commission'))],
        ];
    }

    /** @return Laid */
    private function departments(DecisionSheet $sheet): array
    {
        $rows = $this->departments->in($sheet->range);
        $sums = ['income', 'salaries', 'direct', 'profit', 'shared', 'net'];

        return [
            'columns' => [
                self::text('department'), self::money('income', 'net_income'), self::money('salaries'),
                self::money('direct', 'direct_expenses'), self::money('profit', 'direct_profit'),
                self::money('shared', 'shared_part'), self::money('net', 'net_profit'),
            ],
            'rows' => array_map(fn (array $row) => [
                $row['department']->name, ...array_map(fn (string $key) => $row[$key], $sums),
            ], $rows),
            'totals' => array_combine($sums, array_map(fn (string $key) => Money::sum(array_column($rows, $key)), $sums)),
        ];
    }

    /** @return Laid */
    private function clients(DecisionSheet $sheet): array
    {
        $lines = $this->clients->in($sheet->range, function (Builder $query) use ($sheet) {
            $query
                ->when($sheet->service !== null, fn (Builder $query) => $query->where('income_entries.service_id', $sheet->service))
                ->when($sheet->seller !== null, fn (Builder $query) => $query->soldBy($sheet->seller));
        });

        $limit = (int) Settings::asOf('alert_top_client_share_max', $sheet->range->end);
        $rows = [];

        foreach ($lines as $index => $line) {
            $rows[] = [
                $index + 1,
                $line['client']->name,
                $line['count'],
                $line['net'],
                $line['share'],
                $line['state'] === null ? null : __('reports.clients.'.$line['state']),
                $line['state'] !== null && $line['share'] > $limit
                    ? __('reports.clients.concentrated', ['limit' => Format::digits((string) $limit)])
                    : null,
            ];
        }

        $paying = count(array_filter($lines, fn (array $line) => $line['state'] !== null && $line['count'] > 0));
        $net = Money::sum(array_map(fn (array $line) => $line['state'] === null ? null : $line['net'], $lines));

        if ($paying > 0) {
            $rows[] = [null, __('reports.clients.average'), null, Money::divide($net, $paying), null, null, null];
        }

        return [
            'columns' => [
                self::number('rank'), self::text('client'), self::number('collections'), self::money('net_income'),
                Column::percent('share', __('common.labels.percent')), self::text('state'), self::text('remark'),
            ],
            'rows' => $rows,
            'totals' => ['net_income' => Money::sum(array_column($lines, 'net'))],
        ];
    }

    /** @return Laid */
    private function sources(DecisionSheet $sheet): array
    {
        $rows = $this->clients->sources($sheet->range);

        return [
            'columns' => [
                self::text('source'), self::money('spent'), self::number('new_clients'),
                self::money('net_income'), self::money('client_cost'), self::text('return'),
            ],
            'rows' => array_map(fn (array $row) => [
                $row['source']->name, $row['spent'], $row['clients'], $row['net'], $row['cost'], self::times($row['return']),
            ], $rows),
            'totals' => [
                'spent' => Money::sum(array_column($rows, 'spent')),
                'new_clients' => array_sum(array_column($rows, 'clients')),
                'net_income' => Money::sum(array_column($rows, 'net')),
            ],
        ];
    }

    /** @return Laid */
    private function sales(DecisionSheet $sheet): array
    {
        $rows = $this->staff->sales($sheet->range);

        return [
            'columns' => [
                self::text('employee'), self::number('months_worked'), self::money('cost'),
                self::money('net_income'), self::text('multiple'),
            ],
            'rows' => array_map(fn (array $row) => [
                $row['employee']->name, $row['months'], $row['cost'], $row['net'], self::times($row['multiple']),
            ], $rows),
            'totals' => [
                'cost' => Money::sum(array_column($rows, 'cost')),
                'net_income' => Money::sum(array_column($rows, 'net')),
            ],
        ];
    }

    /** @return Laid */
    private function turnover(DecisionSheet $sheet): array
    {
        $rows = $this->staff->leavers($sheet->range);
        $lines = array_map(fn (array $row) => [
            $row['employee']->name,
            $row['employee']->started_on->toDateString(),
            $row['employee']->ended_on->toDateString(),
            $row['months'],
            $row['cost'],
        ], $rows);

        if ($rows !== []) {
            $lines[] = [
                __('reports.turnover.average'), null, null,
                (int) round(array_sum(array_column($rows, 'months')) / count($rows)),
                Money::divide(Money::sum(array_column($rows, 'cost')), count($rows)),
            ];
        }

        return [
            'columns' => [
                self::text('employee'), self::date('started_on'), self::date('ended_on'),
                self::number('months_worked'), self::money('cost'),
            ],
            'rows' => $lines,
            'totals' => ['cost' => Money::sum(array_column($rows, 'cost'))],
        ];
    }

    /** @return Laid */
    private function trend(): array
    {
        $percent = fn (string $key) => Column::percent($key, __('reports.columns.'.$key));

        return [
            'columns' => [
                self::text('year'), self::money('net_income'), self::money('company_expenses'), self::money('net_profit'),
                $percent('margin'), $percent('income_growth'), $percent('expenses_growth'),
            ],
            'rows' => array_map(fn (array $row) => [
                $row['estimated']
                    ? __('reports.trend.estimated', ['year' => Format::digits((string) $row['year'])])
                    : Format::digits((string) $row['year']),
                $row['income'], $row['expenses'], $row['profit'], $row['margin'], $row['income_growth'], $row['expenses_growth'],
            ], $this->trend->years()),
            'totals' => [],
        ];
    }

    /** @return Laid */
    private function serviceYears(): array
    {
        return [
            'columns' => [
                self::text('year'), self::text('service'), self::money('net_income'),
                Column::percent('share', __('common.labels.percent')),
            ],
            'rows' => array_map(fn (array $row) => [
                Format::digits((string) $row['year']), $row['service'], $row['net'], $row['share'],
            ], $this->trend->services()),
            'totals' => [],
        ];
    }

    private static function text(string $key): Column
    {
        return Column::text($key, __('reports.columns.'.$key));
    }

    private static function money(string $key, ?string $label = null): Column
    {
        return Column::money($key, __('reports.columns.'.($label ?? $key)));
    }

    private static function number(string $key): Column
    {
        return Column::number($key, __('reports.columns.'.$key));
    }

    private static function date(string $key): Column
    {
        return Column::date($key, __('reports.columns.'.$key));
    }

    /**
     * "4.2×": income for each pound it cost.
     */
    private static function times(?string $value): ?string
    {
        return $value === null ? null : Format::number($value, 1).'×';
    }
}
