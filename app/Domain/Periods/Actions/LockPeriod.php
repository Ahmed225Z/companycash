<?php

namespace App\Domain\Periods\Actions;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Models\PeriodLock;
use App\Support\ActivityLogger;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Closes a month, once it has been reviewed (§4).
 *
 * Two things say it has not been. A month still running has movements to
 * come, and closing it would stop tomorrow's receipt. And a movement
 * still waiting for approval is a figure nobody has decided about: closed
 * over it, the month's total would move the day it was approved, which is
 * the one thing a closed month promises not to do.
 */
class LockPeriod
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws PeriodException
     */
    public function handle(DateTimeInterface|string $month): PeriodLock
    {
        $start = Carbon::parse($month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        if ($end->gte(now())) {
            throw PeriodException::notOver($start);
        }

        return DB::transaction(function () use ($start, $end) {
            if (PeriodLock::query()->where('month', $start->toDateString())->exists()) {
                throw PeriodException::alreadyClosed($start);
            }

            $waiting = IncomeEntry::query()->waiting()->collectedBetween($start, $end)->count()
                + Expense::query()->waiting()->between($start, $end)->count();

            if ($waiting > 0) {
                throw PeriodException::waiting($start, $waiting);
            }

            $lock = PeriodLock::create(['month' => $start, 'locked_by' => Auth::id()]);
            $lock->mark(true);

            $this->log->record('created', $lock, $this->log->arriving($lock));

            return $lock;
        });
    }
}
