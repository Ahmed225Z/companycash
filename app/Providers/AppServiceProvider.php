<?php

namespace App\Providers;

use App\Domain\Expenses\Models\CategoryLimitOverride;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Stored in activity_logs and anywhere else a model is referenced by
        // name, so the data stays readable and survives the code moving.
        Relation::enforceMorphMap([
            'user' => User::class,
            'expense' => Expense::class,
            'expense_category' => ExpenseCategory::class,
            'category_limit_override' => CategoryLimitOverride::class,
        ]);

        // Assigning an attribute that is not fillable is a mistake, not
        // something to swallow silently — money fields are too easy to miss.
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
    }
}
