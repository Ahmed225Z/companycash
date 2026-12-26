<?php

namespace App\Domain\Reporting\Services;

use App\Domain\Catalog\Models\Service;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Income\Services\IncomeAnalytics;
use App\Support\Money;

/**
 * Year against year, from the first one with a movement in it (§10).
 *
 * The year that is not over is stretched to twelve months before it is
 * compared: eight months against twelve would read as a collapse every
 * August. Its real figures are given beside the stretched ones.
 */
final class YearlyTrend
{
    public function __construct(
        private readonly ProfitLedger $ledger,
        private readonly IncomeAnalytics $income,
    ) {}

    /**
     * @return list<array{year: int, estimated: bool, income: string, expenses: string, profit: string, margin: ?float, income_growth: ?float, expenses_growth: ?float}>
     */
    public function years(): array
    {
        $years = [];

        foreach ($this->ledger->months(DateRange::unbounded()) as $month => $figures) {
            $years[(int) substr($month, 0, 4)][] = $figures;
        }

        $rows = [];
        $before = null;

        foreach ($years as $year => $months) {
            $total = ProfitLedger::total($months);
            $running = $year === today()->year && today()->month < 12;
            $full = $running
                ? array_map(fn (string $sum) => Money::divide(Money::multiply($sum, 12), today()->month), $total)
                : $total;

            if ($running) {
                $rows[] = self::row($year, false, $total, null);
            }

            $rows[] = self::row($year, $running, $full, $before);
            $before = $full;
        }

        return $rows;
    }

    /**
     * What each service brought in each year, and how much of the year
     * that was.
     *
     * @return list<array{year: int, service: string, net: string, share: float}>
     */
    public function services(): array
    {
        $names = Service::query()->get()->keyBy('id');

        $rows = $this->income->entries(DateRange::unbounded())
            ->selectRaw('substr(collected_at, 1, 4) as year, service_id, SUM(net_egp) as net')
            ->groupByRaw('substr(collected_at, 1, 4), service_id')
            ->orderBy('year')
            ->toBase()
            ->get();

        $lines = [];

        foreach ($rows->groupBy('year') as $year => $of) {
            $whole = Money::sum($of->pluck('net'));

            foreach ($of->sort(fn (object $a, object $b) => Money::compare($b->net, $a->net)) as $row) {
                $lines[] = [
                    'year' => (int) $year,
                    'service' => (string) $names->get($row->service_id)?->name,
                    'net' => Money::of($row->net),
                    'share' => Money::percentOf($row->net, $whole),
                ];
            }
        }

        return $lines;
    }

    /**
     * @param  array{income: string, expenses: string, profit: string}  $figures
     * @param  array{income: string, expenses: string, profit: string}|null  $before
     * @return array{year: int, estimated: bool, income: string, expenses: string, profit: string, margin: ?float, income_growth: ?float, expenses_growth: ?float}
     */
    private static function row(int $year, bool $estimated, array $figures, ?array $before): array
    {
        return ['year' => $year, 'estimated' => $estimated] + $figures + [
            'margin' => Money::isPositive($figures['income'])
                ? Money::percentOf($figures['profit'], $figures['income'])
                : null,
            'income_growth' => self::growth($figures['income'], $before['income'] ?? null),
            'expenses_growth' => self::growth($figures['expenses'], $before['expenses'] ?? null),
        ];
    }

    /**
     * Null where there is nothing to grow from: a first year has not grown
     * by infinity.
     */
    private static function growth(string $now, ?string $before): ?float
    {
        return $before === null || ! Money::isPositive($before)
            ? null
            : Money::percentOf(Money::subtract($now, $before), $before);
    }
}
