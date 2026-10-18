<?php

namespace App\Domain\Expenses\Observers;

use App\Domain\Expenses\Models\Expense;
use App\Support\AnalyticsCache;

/**
 * Any change to spending retires the cached statistics, so the dashboard
 * never shows a total that predates the expense the user just saved.
 */
class ExpenseObserver
{
    public function created(Expense $expense): void
    {
        AnalyticsCache::bump();
    }

    public function updated(Expense $expense): void
    {
        AnalyticsCache::bump();
    }

    public function deleted(Expense $expense): void
    {
        AnalyticsCache::bump();
    }

    public function restored(Expense $expense): void
    {
        AnalyticsCache::bump();
    }

    public function forceDeleted(Expense $expense): void
    {
        AnalyticsCache::bump();
    }
}
