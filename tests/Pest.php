<?php

use App\Support\Memo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Insert a category straight through the query builder.
 *
 * The Eloquent models arrive in P1.4, so the schema phases are verified
 * against the database itself.
 */
function insertCategory(array $attributes = []): int
{
    return DB::table('expense_categories')->insertGetId(array_merge([
        'name_ar' => 'الكهرباء',
        'name_en' => 'Electricity',
        'slug' => 'category-'.uniqid(),
    ], $attributes));
}

function insertExpense(array $attributes = []): int
{
    $category = $attributes['expense_category_id'] ?? insertCategory();

    return DB::table('expenses')->insertGetId(array_merge([
        'expense_category_id' => $category,
        // The column is NOT NULL since P12.3, and these rows go in behind
        // the action that fills it — so the action's rule is kept by hand:
        // the category's department, or the shared one.
        'department_id' => sharedDepartmentFor($category),
        // And the account, NOT NULL since P12.5, by the same rule the
        // action keeps: the default one.
        'account_id' => defaultAccountId(),
        'amount' => 1250.00,
        'spent_at' => '2026-10-01',
    ], $attributes));
}

/**
 * The department a raw row should carry: what the category suggests, or
 * the shared one. The same answer Department::forCategory gives, read
 * through the query builder for the schema phases that have no models.
 */
function sharedDepartmentFor(?int $category = null): ?int
{
    $suggested = $category === null
        ? null
        : DB::table('expense_categories')->where('id', $category)->value('default_department_id');

    return $suggested
        ?? DB::table('departments')->where('is_shared', true)->value('id')
        ?? DB::table('departments')->orderBy('id')->value('id');
}

/**
 * The account a raw row should come out of: the default one.
 *
 * The same answer Account::default() gives, read through the query
 * builder for the schema phases that have no models.
 */
function defaultAccountId(): ?int
{
    return DB::table('accounts')->where('is_default', true)->value('id')
        ?? DB::table('accounts')->orderBy('id')->value('id');
}

/**
 * Forget every cached answer, both layers of it.
 *
 * A figure is held in two places: the cache store, which survives the
 * request, and the Memo, which does not (D-070). A test that measures
 * what a screen costs to read cold, or that changes rows behind
 * Eloquent's back and wants the new ones, has to drop both -- dropping
 * the store alone leaves the request still answering from memory.
 */
function flushCaches(): void
{
    Cache::flush();

    Memo::flush();
}
