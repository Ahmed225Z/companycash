<?php

namespace App\Domain\Treasury\Services;

use App\Domain\Capital\Services\NetPosition;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Income\Models\IncomeDirectCost;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Treasury\Models\Account;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * Where the money is: every account, on a day (§10).
 *
 * In, minus out, minus the direct costs paid from it. What came in is the
 * gross the client paid and not the net: the tax inside it has not been
 * handed over yet and is still in the account, and the direct costs leave
 * from whichever account paid them, which need not be the one the money
 * arrived in (§6).
 *
 * Everything is in pounds at the rate of the day it moved (§2 principle
 * 6), and it is cumulative from the first movement, since a balance is
 * not a period.
 */
final class AccountBalances
{
    /**
     * @return list<array{account: Account, in: string, out: string, costs: string, balance: string}>
     */
    public function on(?Carbon $day = null): array
    {
        $in = $this->sums(IncomeEntry::query()->approved(), 'collected_at', 'amount_egp', $day);
        $out = $this->sums(Expense::query()->approved(), 'spent_at', 'amount', $day);
        $costs = $this->costs($day);
        $capital = NetPosition::byAccount($day);

        $rows = [];

        foreach (Account::query()->ordered()->get() as $account) {
            $id = $account->getKey();

            $row = [
                'in' => $in[$id] ?? '0.00',
                'out' => $out[$id] ?? '0.00',
                'costs' => $costs[$id] ?? '0.00',
                'capital' => $capital[$id] ?? '0.00',
            ];

            // An account switched off and never used has nothing to say.
            if (! $account->is_active && array_filter($row, fn (string $sum) => ! Money::isZero($sum)) === []) {
                continue;
            }

            $rows[] = ['account' => $account] + $row + [
                'balance' => Money::add(
                    Money::subtract(Money::subtract($row['in'], $row['out']), $row['costs']),
                    $row['capital'],
                ),
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, string>
     */
    private function sums($query, string $date, string $amount, ?Carbon $day): array
    {
        return $query
            ->when($day !== null, fn ($query) => $query->where($date, '<=', $day->toDateString()))
            ->selectRaw("account_id, SUM($amount) as total")
            ->groupBy('account_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(int) $row->account_id => Money::of($row->total)])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function costs(?Carbon $day): array
    {
        $entries = IncomeEntry::query()
            ->approved()
            ->when($day !== null, fn ($query) => $query->where('collected_at', '<=', $day->toDateString()))
            ->select('id');

        return IncomeDirectCost::query()
            ->whereIn('income_entry_id', $entries)
            ->selectRaw('account_id, SUM(cost_egp) as total')
            ->groupBy('account_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(int) $row->account_id => Money::of($row->total)])
            ->all();
    }
}
