<?php

namespace App\Domain\Reporting\Services;

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientSource;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Income\Services\IncomeAnalytics;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who the income comes from, and what it cost to bring them (§10).
 *
 * A client is new in the period their first collection falls in, and has
 * stopped when the period before this one had them and this one does not.
 * Both are read from the money rather than from a field somebody keeps up
 * to date.
 */
final class ClientReadings
{
    public const NEW = 'new';

    public const CONTINUING = 'continuing';

    public const STOPPED = 'stopped';

    public function __construct(private readonly IncomeAnalytics $income) {}

    /**
     * Every client with money in the period, the biggest first, and then
     * the ones who stopped.
     *
     * @param  (callable(Builder<IncomeEntry>): mixed)|null  $only  which movements to read
     * @return list<array{client: Client, count: int, net: string, share: float, state: ?string}>
     */
    public function in(DateRange $range, ?callable $only = null): array
    {
        $sums = $this->sums($range, $only);
        $firsts = $this->firsts();
        $before = $range->previous();
        $earlier = $before === null ? [] : $this->sums($before, $only);

        $clients = Client::query()->findMany(array_keys($sums + $earlier))->keyBy('id');
        $whole = Money::sum(array_column($sums, 'net'));
        $rows = [];

        foreach ($sums + array_diff_key($earlier, $sums) as $id => $line) {
            $client = $clients->get($id);
            $stopped = ! isset($sums[$id]);

            // A month imported as one figure is income and nobody's.
            if ($client === null || ($stopped && $client->is_system)) {
                continue;
            }

            $rows[] = [
                'client' => $client,
                'count' => $stopped ? 0 : $line['count'],
                'net' => $stopped ? '0.00' : $line['net'],
                'share' => $stopped ? 0.0 : Money::percentOf($line['net'], $whole),
                'state' => match (true) {
                    $client->is_system => null,
                    $stopped => self::STOPPED,
                    $range->start !== null && ($firsts[$id] ?? '') >= $range->start->toDateString() => self::NEW,
                    default => self::CONTINUING,
                },
            ];
        }

        usort($rows, fn (array $a, array $b) => Money::compare($b['net'], $a['net']));

        return $rows;
    }

    /**
     * What each channel cost and what it brought.
     *
     * @return list<array{source: ClientSource, spent: string, clients: int, net: string, cost: ?string, return: ?string}>
     */
    public function sources(DateRange $range): array
    {
        $sums = $this->sums($range);
        $new = array_filter($this->firsts(), fn (string $day) => $range->contains($day));
        $of = Client::query()->real()->whereNotNull('source_id')->pluck('source_id', 'id');
        $rows = [];

        foreach (ClientSource::query()->ordered()->get() as $source) {
            $brought = array_filter(array_keys($new), fn (int $id) => (int) $of->get($id) === $source->getKey());
            $net = Money::sum(array_map(fn (int $id) => $sums[$id]['net'] ?? null, $brought));
            $spent = $this->spentOn($source, $range);

            if ($brought === [] && Money::isZero($spent)) {
                continue;
            }

            $rows[] = [
                'source' => $source,
                'spent' => $spent,
                'clients' => count($brought),
                'net' => $net,
                'cost' => $brought === [] || Money::isZero($spent) ? null : Money::divide($spent, count($brought)),
                'return' => Money::isZero($spent) ? null : Money::divide($net, $spent),
            ];
        }

        usort($rows, fn (array $a, array $b) => Money::compare($b['net'], $a['net']));

        return $rows;
    }

    /**
     * @param  (callable(Builder<IncomeEntry>): mixed)|null  $only
     * @return array<int, array{count: int, net: string}>
     */
    private function sums(DateRange $range, ?callable $only = null): array
    {
        return $this->income->entries($range)
            ->tap($only ?? fn () => null)
            ->selectRaw('client_id, COUNT(*) as entries, SUM(net_egp) as net')
            ->groupBy('client_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(int) $row->client_id => [
                'count' => (int) $row->entries,
                'net' => Money::of($row->net),
            ]])
            ->all();
    }

    /**
     * The day each client first paid for anything.
     *
     * @return array<int, string>
     */
    private function firsts(): array
    {
        return IncomeEntry::query()
            ->approved()
            ->selectRaw('client_id, MIN(collected_at) as day')
            ->groupBy('client_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(int) $row->client_id => substr((string) $row->day, 0, 10)])
            ->all();
    }

    private function spentOn(ClientSource $source, DateRange $range): string
    {
        $category = $source->expense_category_id === null
            ? null
            : ExpenseCategory::withTrashed()->find($source->expense_category_id);

        return $category === null ? '0.00' : Money::of(Expense::query()
            ->approved()
            ->within($range)
            ->whereIn('expense_category_id', ExpenseCategory::withTrashed()->inBranchOf($category)->select('id'))
            ->sum('amount'));
    }
}
