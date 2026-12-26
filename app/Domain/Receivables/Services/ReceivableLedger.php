<?php

namespace App\Domain\Receivables\Services;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Receivables\Enums\ReceivableStatus;
use App\Domain\Receivables\Models\Receivable;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * What is still owed, by whom, and for how long.
 */
final class ReceivableLedger
{
    /** §7's three ages, by the last day of each. */
    public const AGES = ['0_30', '31_90', 'over_90'];

    /**
     * Work out what has been paid against a receivable, and say so on it.
     *
     * Called by IncomeEntry itself whenever one is saved, approved,
     * trashed or brought back, so the balance goes down without anybody
     * having to remember to do it (§7). A payment in the receivable's own
     * currency is measured at the receivable's rate: a client who owed
     * 1,000 dollars and paid 1,000 dollars owes nothing, whatever the
     * dollar did in between.
     */
    public static function recount(int $id): void
    {
        $receivable = Receivable::query()->find($id);

        if ($receivable === null) {
            return;
        }

        $receivable->paid_egp = Money::sum(
            IncomeEntry::query()
                ->approved()
                ->where('receivable_id', $id)
                ->get(['amount', 'currency', 'amount_egp'])
                ->map(fn (IncomeEntry $entry) => $entry->currency === $receivable->currency
                    ? Money::multiply($entry->amount, $receivable->fx_rate)
                    : $entry->amount_egp),
        );

        // A written-off debt stays written off when the client pays after
        // all: its expense is in a month that has been read (§7).
        if ($receivable->status !== ReceivableStatus::BadDebt) {
            $receivable->status = Money::isZero($receivable->remaining())
                ? ReceivableStatus::Paid
                : ReceivableStatus::Open;
        }

        if ($receivable->isDirty()) {
            $receivable->save();
        }
    }

    /**
     * What each client owes that is past its day, by age.
     *
     * @return array<int, array{client: string, not_due: string, 0_30: string, 31_90: string, over_90: string, total: string}>
     */
    public function aging(?Carbon $day = null): array
    {
        $day = ($day ?? today())->toDateString();
        $rows = [];

        Receivable::query()->open()->with('client')->orderBy('due_at')
            ->each(function (Receivable $receivable) use (&$rows, $day) {
                $id = $receivable->client_id;

                $rows[$id] ??= ['client' => $receivable->client->name]
                    + array_fill_keys(['not_due', ...self::AGES, 'total'], '0.00');

                $age = $receivable->due_at->toDateString() > $day
                    ? 'not_due'
                    : self::age($receivable->daysLate($day));

                foreach ([$age, 'total'] as $column) {
                    $rows[$id][$column] = Money::add($rows[$id][$column], $receivable->remaining());
                }
            });

        uasort($rows, fn (array $a, array $b) => Money::compare($b['total'], $a['total']));

        return $rows;
    }

    /**
     * Everything later than this many days.
     *
     * @return array{count: int, total: string}
     */
    public function overdue(int $days, ?Carbon $day = null): array
    {
        $late = Receivable::query()
            ->open()
            ->whereDate('due_at', '<', ($day ?? today())->copy()->subDays($days)->toDateString())
            ->get();

        return [
            'count' => $late->count(),
            'total' => Money::sum($late->map(fn (Receivable $receivable) => $receivable->remaining())),
        ];
    }

    /**
     * The debts written off, by the year of the decision and the client.
     *
     * @return list<array{year: string, client: string, description: string, amount: string}>
     */
    public function badDebts(DateRange $range): array
    {
        return Receivable::query()
            ->where('status', ReceivableStatus::BadDebt->value)
            ->when($range->start !== null, fn ($query) => $query->whereDate('written_off_at', '>=', $range->start->toDateString()))
            ->when($range->end !== null, fn ($query) => $query->whereDate('written_off_at', '<=', $range->end->toDateString()))
            ->with(['client', 'badDebt'])
            ->orderBy('written_off_at')
            ->get()
            ->map(fn (Receivable $receivable) => [
                'year' => $receivable->written_off_at->format('Y'),
                'client' => $receivable->client->name,
                'description' => $receivable->description,
                'amount' => Money::of($receivable->badDebt?->amount),
            ])
            ->all();
    }

    private static function age(int $days): string
    {
        return match (true) {
            $days <= 30 => '0_30',
            $days <= 90 => '31_90',
            default => 'over_90',
        };
    }
}
