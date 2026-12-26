<?php

namespace App\Livewire\Periods;

use App\Domain\Access\Enums\Ability;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Periods\Actions\LockPeriod;
use App\Domain\Periods\Actions\UnlockPeriod;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Models\PeriodLock;
use App\Support\ActivityLogger;
use App\Support\Format;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The months of a year, and which of them are closed (§4, P12.11).
 *
 * Each month says what there was to review — how many expenses, how many
 * collections, and how many are still waiting for approval, since those
 * are what stops it being closed. The figures themselves are the ledger's
 * (P12.13) and are not added up a second time here.
 */
class Table extends Component
{
    public const DIALOG = 'period-unlock';

    #[Url(except: '')]
    public string $year = '';

    /** The month the open dialog is about to open again, as Y-m. */
    public string $unlocking = '';

    public string $reason = '';

    public function mount(): void
    {
        $this->authorize(Ability::LockPeriod->value);
    }

    public function lock(string $month, LockPeriod $action): void
    {
        $this->authorize(Ability::LockPeriod->value);

        $start = $this->month($month);

        try {
            $action->handle($start);
        } catch (PeriodException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), variant: 'danger');

            return;
        }

        $this->dispatch('toast', message: __('periods.messages.locked', [
            'month' => Format::monthYear($start),
        ]), variant: 'success');
    }

    public function confirmUnlock(string $month): void
    {
        $this->authorize(Ability::UnlockPeriod->value);

        $this->unlocking = $this->month($month)->format('Y-m');
        $this->reason = '';
        $this->resetValidation();

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function unlock(UnlockPeriod $action): void
    {
        $this->authorize(Ability::UnlockPeriod->value);

        $this->validate(['reason' => ['required', 'string', 'max:'.ActivityLogger::REASON_LIMIT]], [
            'reason.required' => __('periods.errors.reason_missing'),
        ]);

        $start = $this->month($this->unlocking);

        // Already open is the state that was asked for: somebody else got
        // there first, and there is nothing to record.
        $lock = PeriodLock::query()->where('month', $start->toDateString())->first();

        if ($lock !== null) {
            $action->handle($lock, $this->reason);
        }

        $this->unlocking = '';
        $this->reason = '';

        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->dispatch('toast', message: __('periods.messages.unlocked', [
            'month' => Format::monthYear($start),
        ]), variant: 'success');
    }

    public function render(): View
    {
        $years = $this->years();
        $year = in_array((int) $this->year, $years, true) ? (int) $this->year : $years[0];

        return view('livewire.periods.table', [
            'months' => $this->months($year),
            'years' => array_combine($years, $years),
            'shown' => $year,
        ]);
    }

    /**
     * The months of the year that have started, newest first.
     *
     * @return list<array{key: string, start: Carbon, expenses: int, income: int, waiting: int, over: bool, lock: ?PeriodLock}>
     */
    private function months(int $year): array
    {
        $from = Carbon::create($year)->startOfDay();
        $to = $from->copy()->endOfYear();

        $expenses = $this->perMonth(Expense::query(), 'spent_at', $from, $to);
        $income = $this->perMonth(IncomeEntry::query(), 'collected_at', $from, $to);
        $waiting = $this->perMonth(IncomeEntry::query()->waiting(), 'collected_at', $from, $to);
        $unpaid = $this->perMonth(Expense::query()->waiting(), 'spent_at', $from, $to);

        $locks = PeriodLock::query()
            ->with('closer')
            ->whereBetween('month', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->keyBy(fn (PeriodLock $lock) => $lock->month->format('Y-m'));

        $months = [];

        for ($number = 12; $number >= 1; $number--) {
            $start = Carbon::create($year, $number)->startOfDay();

            if ($start->isFuture()) {
                continue;
            }

            $key = $start->format('Y-m');

            $months[] = [
                'key' => $key,
                'start' => $start,
                'expenses' => $expenses[$key] ?? 0,
                'income' => $income[$key] ?? 0,
                'waiting' => ($waiting[$key] ?? 0) + ($unpaid[$key] ?? 0),
                'over' => $start->copy()->endOfMonth()->isPast(),
                'lock' => $locks->get($key),
            ];
        }

        return $months;
    }

    /**
     * How many rows each month holds.
     *
     * Grouped by day in the database and folded into months here, because
     * the two drivers have no word in common for "the month of a date".
     *
     * @return array<string, int>
     */
    private function perMonth(Builder $query, string $column, Carbon $from, Carbon $to): array
    {
        $days = $query
            ->whereBetween($column, [$from->toDateString(), $to->toDateString()])
            ->toBase()
            ->groupBy($column)
            ->selectRaw($column.' as day, count(*) as aggregate')
            ->pluck('aggregate', 'day');

        $months = [];

        foreach ($days as $day => $count) {
            $key = substr((string) $day, 0, 7);
            $months[$key] = ($months[$key] ?? 0) + (int) $count;
        }

        return $months;
    }

    /**
     * Every year from the first movement to this one, newest first.
     *
     * @return list<int>
     */
    private function years(): array
    {
        $current = (int) now()->year;

        $first = collect([
            Expense::query()->toBase()->min('spent_at'),
            IncomeEntry::query()->toBase()->min('collected_at'),
        ])->filter()->map(fn (string $day) => (int) substr($day, 0, 4))->min() ?? $current;

        return range($current, min($first, $current));
    }

    /**
     * A month that arrived from the browser, or a 404.
     */
    private function month(string $value): Carbon
    {
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1, 404);

        return Carbon::parse($value.'-01')->startOfDay();
    }
}
