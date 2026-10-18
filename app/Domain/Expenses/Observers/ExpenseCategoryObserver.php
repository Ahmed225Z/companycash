<?php

namespace App\Domain\Expenses\Observers;

use App\Domain\Expenses\Models\ExpenseCategory;
use App\Support\AnalyticsCache;

/**
 * Moving, renaming or retiring a category changes how spending rolls up,
 * so the cached statistics go with it.
 */
class ExpenseCategoryObserver
{
    public function created(ExpenseCategory $category): void
    {
        AnalyticsCache::bump();
    }

    public function updated(ExpenseCategory $category): void
    {
        AnalyticsCache::bump();
    }

    public function deleted(ExpenseCategory $category): void
    {
        AnalyticsCache::bump();
    }

    public function restored(ExpenseCategory $category): void
    {
        AnalyticsCache::bump();
    }

    public function forceDeleted(ExpenseCategory $category): void
    {
        AnalyticsCache::bump();
    }
}
