<?php

namespace App\Domain\Income\Services;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Income\Models\IncomeDirectCost;
use App\Domain\Income\Models\IncomeEntry;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The income side, read over a period.
 *
 * Everything is summed off the columns the engine stored (§2 principle 2)
 * and nothing is worked out again, so a rate that moved since cannot move
 * a month that is over. Movements still waiting for approval are in none
 * of it (§15-5), and neither is anything in the trash.
 */
final class IncomeAnalytics
{
    /**
     * Each month that collected something, keyed `Y-m`, in order.
     *
     * @return array<string, array{count: int, gross: string, costs: string, tax: string, net: string}>
     */
    public function months(DateRange $range): array
    {
        return $this->entries($range)
            ->selectRaw('substr(collected_at, 1, 7) as bucket, COUNT(*) as entries')
            ->selectRaw('SUM(amount_egp) as gross, SUM(direct_cost_egp) as costs, SUM(tax_egp) as tax, SUM(net_egp) as net')
            ->groupByRaw('substr(collected_at, 1, 7)')
            ->orderBy('bucket')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(string) $row->bucket => [
                'count' => (int) $row->entries,
                'gross' => Money::of($row->gross),
                'costs' => Money::of($row->costs),
                'tax' => Money::of($row->tax),
                'net' => Money::of($row->net),
            ]])
            ->all();
    }

    /**
     * The tax the company holds for somebody else, month by month (§2
     * principle 4): what was stored on the movements marked as invoices.
     *
     * @return array<string, array{count: int, gross: string, tax: string}>
     */
    public function taxes(DateRange $range): array
    {
        return $this->entries($range)
            ->where('tax_egp', '>', 0)
            ->selectRaw('substr(collected_at, 1, 7) as bucket, COUNT(*) as entries, SUM(amount_egp) as gross, SUM(tax_egp) as tax')
            ->groupByRaw('substr(collected_at, 1, 7)')
            ->orderBy('bucket')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(string) $row->bucket => [
                'count' => (int) $row->entries,
                'gross' => Money::of($row->gross),
                'tax' => Money::of($row->tax),
            ]])
            ->all();
    }

    /**
     * What was spent on clients, by kind of cost and by client under it.
     *
     * For reading only. This money was deducted from the income already
     * (§2 principle 3), so no expense total may ever add it.
     *
     * @return Collection<int, object{type_id: int, client_id: int, lines: int, total: string}>
     */
    public function clientCosts(DateRange $range): Collection
    {
        return IncomeDirectCost::query()
            ->join('income_entries', 'income_entries.id', '=', 'income_direct_costs.income_entry_id')
            ->whereIn('income_entries.id', $this->entries($range)->select('income_entries.id'))
            ->selectRaw('income_direct_costs.cost_type_id as type_id, income_entries.client_id as client_id')
            ->selectRaw('COUNT(*) as line_count, SUM(income_direct_costs.cost_egp) as total')
            ->groupBy('income_direct_costs.cost_type_id', 'income_entries.client_id')
            ->toBase()
            ->get()
            ->map(fn (object $row) => (object) [
                'type_id' => (int) $row->type_id,
                'client_id' => (int) $row->client_id,
                'lines' => (int) $row->line_count,
                'total' => Money::of($row->total),
            ]);
    }

    /**
     * The movements that count, in this period.
     *
     * @return Builder<IncomeEntry>
     */
    public function entries(DateRange $range): Builder
    {
        return IncomeEntry::query()
            ->approved()
            ->when($range->start !== null, fn (Builder $query) => $query->where('collected_at', '>=', $range->start->toDateString()))
            ->when($range->end !== null, fn (Builder $query) => $query->where('collected_at', '<=', $range->end->toDateString()));
    }
}
