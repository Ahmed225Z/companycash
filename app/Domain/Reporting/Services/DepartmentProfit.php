<?php

namespace App\Domain\Reporting\Services;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Services\KnownCategories;
use App\Domain\Income\Services\IncomeAnalytics;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which team earns and which one costs (§10).
 *
 * Net income − the team's salaries − what it spent = the direct profit;
 * minus its part of the shared department = the net. How the shared money
 * is parted is a setting with a date of effect, read at the end of the
 * period, so last year goes on being parted the way it was.
 *
 * Whatever cannot be parted stays on the shared department's own row, so
 * the rows always come to the company's profit (ProfitLedger) exactly.
 */
final class DepartmentProfit
{
    public function __construct(private readonly IncomeAnalytics $income) {}

    /**
     * @return list<array{department: Department, income: string, salaries: string, direct: string, profit: string, shared: string, net: string}>
     */
    public function in(DateRange $range): array
    {
        $income = $this->income->entries($range)
            ->join('services', 'services.id', '=', 'income_entries.service_id')
            ->groupBy('services.department_id')
            ->selectRaw('services.department_id as department, SUM(income_entries.net_egp) as total')
            ->toBase()
            ->pluck('total', 'department');

        // An advance is a salary paid early, so it is the team's salary
        // in the month the money left.
        $people = KnownCategories::under(KnownCategories::SALARIES, KnownCategories::ADVANCES);
        $salaries = $this->spent($range, fn (Builder $query) => $query->whereIn('expense_category_id', $people));
        $direct = $this->spent($range, fn (Builder $query) => $query->whereNotIn('expense_category_id', $people));

        $shared = Department::shared();
        $rows = [];

        foreach (Department::query()->ordered()->get() as $department) {
            $id = $department->getKey();
            $row = [
                'department' => $department,
                'income' => Money::of($income[$id] ?? 0),
                'salaries' => $salaries[$id] ?? '0.00',
                'direct' => $direct[$id] ?? '0.00',
            ];
            $row['profit'] = Money::subtract(Money::subtract($row['income'], $row['salaries']), $row['direct']);
            $row['shared'] = '0.00';
            $row['net'] = $row['profit'];
            $rows[$id] = $row;
        }

        if ($shared !== null) {
            $this->share($rows, $shared->getKey(), $range);
        }

        return array_values(array_filter($rows, fn (array $row) => ! (
            Money::isZero($row['income']) && Money::isZero($row['salaries'])
            && Money::isZero($row['direct']) && Money::isZero($row['shared'])
        )));
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function share(array &$rows, int $shared, DateRange $range): void
    {
        $spent = Money::add($rows[$shared]['salaries'], $rows[$shared]['direct']);
        $weights = Money::isZero($spent) ? [] : $this->weights($rows, $shared, $range);
        $whole = Money::sum($weights);

        if (Money::isZero($whole)) {
            return;
        }

        $left = $spent;
        $last = array_key_last($weights);

        foreach ($weights as $id => $weight) {
            // The last one takes what the rounding left, so the parts are
            // the whole.
            $part = $id === $last ? $left : Money::divide(Money::multiply($spent, $weight), $whole);
            $left = Money::subtract($left, $part);

            $rows[$id]['shared'] = $part;
            $rows[$id]['net'] = Money::subtract($rows[$id]['profit'], $part);
        }

        $rows[$shared]['shared'] = Money::subtract(0, $spent);
        $rows[$shared]['net'] = Money::add($rows[$shared]['profit'], $spent);
    }

    /**
     * How much of the shared money each team answers for. Only the teams
     * that sell something: parting the rent over the administration would
     * be parting one overhead over another.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, string>
     */
    private function weights(array $rows, int $shared, DateRange $range): array
    {
        $day = $range->end ?? today();
        $method = Settings::asOf('shared_allocation_method', $day);

        if ($method === Settings::SHARE_NONE) {
            return [];
        }

        $earning = array_filter(
            array_diff_key($rows, [$shared => true]),
            fn (array $row) => Money::isPositive($row['income']),
        );

        if ($method === Settings::SHARE_REVENUE) {
            return array_map(fn (array $row) => $row['income'], $earning);
        }

        if ($method === Settings::SHARE_EQUAL) {
            return array_map(fn () => '1.00', $earning);
        }

        $working = Employee::query()->employedOn($day)->pluck('id')->flip()->all();
        $heads = array_count_values(array_intersect_key(Employee::departmentIdsOn($day), $working));

        return array_filter(
            array_map(fn (int $count) => Money::of($count), array_intersect_key($heads, $earning)),
            Money::isPositive(...),
        );
    }

    /**
     * @param  callable(Builder<Expense>): mixed  $which
     * @return array<int, string>
     */
    private function spent(DateRange $range, callable $which): array
    {
        return Expense::query()
            ->approved()
            ->within($range)
            ->tap($which)
            ->selectRaw('department_id, SUM(amount) as total')
            ->groupBy('department_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(int) $row->department_id => Money::of($row->total)])
            ->all();
    }
}
