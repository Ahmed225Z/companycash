<?php

namespace App\Domain\Reporting\Services;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Income\Services\IncomeAnalytics;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * Did we make money or lose it (§10): one row per month.
 *
 * Profit is net income minus the company's own spending, and that is the
 * whole formula (§2 principle 3). The net already has the direct costs
 * and the tax out of it, so neither appears as a second deduction here.
 */
final class ProfitLedger
{
    public function __construct(private readonly IncomeAnalytics $income) {}

    /**
     * Every month from the first with a movement to the last, keyed
     * `Y-m`. A quiet month in between is a row of zeros, because in a
     * ledger a gap is a reading; the months before and after are not.
     *
     * @return array<string, array{income: string, expenses: string, profit: string}>
     */
    public function months(DateRange $range): array
    {
        $income = $this->income->months($range);
        $expenses = $this->expenses($range);

        $keys = array_keys($income + $expenses);

        if ($keys === []) {
            return [];
        }

        sort($keys);

        $rows = [];
        $last = end($keys);

        for ($month = Carbon::parse($keys[0].'-01'); $month->format('Y-m') <= $last; $month->addMonth()) {
            $key = $month->format('Y-m');
            $in = $income[$key]['net'] ?? '0.00';
            $out = $expenses[$key] ?? '0.00';

            $rows[$key] = [
                'income' => $in,
                'expenses' => $out,
                'profit' => Money::subtract($in, $out),
            ];
        }

        return $rows;
    }

    /**
     * The months added up, for a year or for the whole period.
     *
     * @param  array<string, array{income: string, expenses: string, profit: string}>  $months
     * @return array{income: string, expenses: string, profit: string}
     */
    public static function total(array $months): array
    {
        return [
            'income' => Money::sum(array_column($months, 'income')),
            'expenses' => Money::sum(array_column($months, 'expenses')),
            'profit' => Money::sum(array_column($months, 'profit')),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function expenses(DateRange $range): array
    {
        return Expense::query()
            ->approved()
            ->within($range)
            ->selectRaw('substr(spent_at, 1, 7) as bucket, SUM(amount) as total')
            ->groupByRaw('substr(spent_at, 1, 7)')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(string) $row->bucket => Money::of($row->total)])
            ->all();
    }
}
