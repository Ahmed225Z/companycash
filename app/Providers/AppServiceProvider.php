<?php

namespace App\Providers;

use App\Domain\Access\Enums\Ability;
use App\Domain\Capital\Models\CapitalMovement;
use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientSource;
use App\Domain\Expenses\Models\CategoryLimitOverride;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Income\Models\IncomeDirectCost;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Organization\Models\Employee;
use App\Domain\Payroll\Models\PayrollSheet;
use App\Domain\Periods\Models\PeriodLock;
use App\Domain\Receivables\Models\Receivable;
use App\Domain\Recurring\Models\RecurringTemplate;
use App\Domain\Treasury\Models\Account;
use App\Domain\Treasury\Models\ExchangeRate;
use App\Models\User;
use App\Policies\ClientPolicy;
use App\Policies\ExpensePolicy;
use App\Policies\IncomeEntryPolicy;
use App\Support\Memo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        /*
         * One request, one copy of the rows every component on the page
         * needs. Scoped rather than a singleton on purpose: the container
         * drops it between requests and between queued jobs, so a worker
         * that handles ten exports does not answer the tenth from the
         * first one's rows -- see Memo.
         */
        $this->app->scoped(Memo::class);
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
            'account' => Account::class,
            // The base data of the income module (§5, P12.6). Named here
            // because the trail points at these rows too: a client's
            // phone number corrected is a line in the log like any other.
            'client' => Client::class,
            'client_source' => ClientSource::class,
            'service' => Service::class,
            'direct_cost_type' => DirectCostType::class,
            'exchange_rate' => ExchangeRate::class,
            // The people the company pays (P12.7). A salary corrected or
            // a transfer recorded is a line in the log like any other,
            // and it is kept against the employee rather than against
            // the line of history, which nobody can open.
            'employee' => Employee::class,
            // The income ledger (P12.9). A collection corrected or a
            // cost line removed is a line in the log like any other, and
            // §3-1 asks for the old value and the new one on every edit.
            'income_entry' => IncomeEntry::class,
            'income_direct_cost' => IncomeDirectCost::class,
            // The closed months (P12.11): closing one and opening one
            // are the two lines that explain every reason after them.
            'period_lock' => PeriodLock::class,
            'capital_movement' => CapitalMovement::class,
            'receivable' => Receivable::class,
            'payroll_sheet' => PayrollSheet::class,
            'recurring_template' => RecurringTemplate::class,
        ]);

        // Assigning an attribute that is not fillable is a mistake, not
        // something to swallow silently — money fields are too easy to miss.
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        /*
         * One Gate per row of the permission matrix, each one asking the
         * account the same question (User::allows). Defined in a loop
         * rather than written out: the abilities are an enum, and a
         * second list of them here is a list that would fall behind the
         * first. This is what makes `can:settings.manage` in the route
         * file, `@can` in a template and `authorize()` in a component all
         * read the matrix in App\Domain\Access\Enums\Role.
         */
        foreach (Ability::cases() as $ability) {
            Gate::define($ability->value, fn (User $user) => $user->allows($ability));
        }

        /*
         * Registered by hand because the model does not live in app/Models,
         * so Laravel's own guess at the policy's name does not find it.
         * The policy is where row 2 of the matrix gets its thirty-day
         * window applied to the movement in front of it.
         */
        Gate::policy(Expense::class, ExpensePolicy::class);

        /*
         * And row 5 applied to one client: the manager and the office manager
         * read every client, the salesperson reads the ones that are
         * theirs, and nobody but the first two deletes one (P12.6).
         */
        Gate::policy(Client::class, ClientPolicy::class);

        /*
         * And rows 1 and 2 applied to one collection: the same abilities
         * and the same thirty days as an expense, measured against the day
         * the money arrived (P12.10).
         */
        Gate::policy(IncomeEntry::class, IncomeEntryPolicy::class);
    }
}
