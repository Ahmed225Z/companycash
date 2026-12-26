<?php

namespace App\Domain\Capital\Services;

use App\Domain\Capital\Enums\CapitalType;
use App\Domain\Capital\Models\CapitalMovement;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Reporting\Services\ProfitLedger;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * §8: paid-in capital + accumulated net profit − withdrawals.
 *
 * The assets and the expenses paid out of capital are read beside the
 * sum and are not in it: an asset is money that changed shape, and an
 * expense funded by capital is in the profit already.
 */
final class NetPosition
{
    public function __construct(private readonly ProfitLedger $ledger) {}

    /**
     * @return array{deposits: string, withdrawals: string, profit: string, position: string, purchases: string, sales: string, funded: string}
     */
    public function on(?Carbon $day = null): array
    {
        $until = $day?->toDateString();
        $sums = $this->sums($until);

        $deposits = $sums[CapitalType::Deposit->value] ?? '0.00';
        $withdrawals = $sums[CapitalType::Withdraw->value] ?? '0.00';
        $profit = ProfitLedger::total($this->ledger->months(new DateRange(null, $day)))['profit'];

        return [
            'deposits' => $deposits,
            'withdrawals' => $withdrawals,
            'profit' => $profit,
            'position' => Money::subtract(Money::add($deposits, $profit), $withdrawals),
            'purchases' => $sums[CapitalType::Purchase->value] ?? '0.00',
            'sales' => $sums[CapitalType::Sale->value] ?? '0.00',
            'funded' => Money::of(Expense::query()
                ->approved()
                ->where('is_capital_funded', true)
                ->when($until !== null, fn ($query) => $query->where('spent_at', '<=', $until))
                ->sum('amount')),
        ];
    }

    /**
     * What each account took in and gave out as capital or as an asset.
     *
     * @return array<int, string> account => signed sum
     */
    public static function byAccount(?Carbon $day = null): array
    {
        $rows = CapitalMovement::query()
            ->until($day?->toDateString())
            ->selectRaw('account_id, type, SUM(amount_egp) as total')
            ->groupBy('account_id', 'type')
            ->toBase()
            ->get();

        $sums = [];

        foreach ($rows as $row) {
            $id = (int) $row->account_id;
            $sums[$id] = CapitalType::from($row->type)->comesIn()
                ? Money::add($sums[$id] ?? null, $row->total)
                : Money::subtract($sums[$id] ?? null, $row->total);
        }

        return $sums;
    }

    /**
     * @return array<string, string>
     */
    private function sums(?string $until): array
    {
        return CapitalMovement::query()
            ->until($until)
            ->selectRaw('type, SUM(amount_egp) as total')
            ->groupBy('type')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [$row->type => Money::of($row->total)])
            ->all();
    }
}
