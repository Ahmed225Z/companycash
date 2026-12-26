<?php

use App\Domain\Access\Enums\Role;
use App\Models\User;
use App\Support\Navigation;
use Database\Seeders\ExpenseCategorySeeder;

/*
| P12.1 — the matrix at the door of every screen.
|
| The table below is the same statement as MatrixTest's, made where it is
| actually enforced: a role, a destination, and whether the page answers
| or refuses. Written as data for the same reason — a screen added later
| with no line here is a screen nobody decided the permission for.
|
| The sidebar is checked against the same list: what somebody may open and
| what they are shown have to be one answer, or the map sends people at
| doors that are shut (D-073).
*/

/**
 * Route name => the roles that may open it.
 *
 * @return array<string, list<Role>>
 */
function screens(): array
{
    return [
        'dashboard' => [Role::Manager, Role::OfficeManager],
        // Row 1 says "income and expenses" in one breath (P12.10).
        'income.index' => [Role::Manager, Role::OfficeManager],
        'expenses.index' => [Role::Manager, Role::OfficeManager],
        // Row 5, and the one screen all three roles open: what differs is
        // the list each of them is shown (P12.6).
        'clients.index' => [Role::Manager, Role::OfficeManager, Role::Sales],
        // The wide half of the same row: the office manager maintains the
        // services and the salesperson does not reach them.
        'base-data.index' => [Role::Manager, Role::OfficeManager],
        // Rows 1 and 8, and the payroll's own row of §9 (D-087..D-089).
        'receivables.index' => [Role::Manager, Role::OfficeManager],
        'recurring.index' => [Role::Manager, Role::OfficeManager],
        'payroll.index' => [Role::Manager, Role::OfficeManager],
        'capital.index' => [Role::Manager],
        'categories.index' => [Role::Manager],
        // The payroll has no row in §4, so the people the company pays
        // sit behind row 9 with the accounts and the trail (P12.7).
        'employees.index' => [Role::Manager],
        'limits.index' => [Role::Manager, Role::OfficeManager],
        'indicators.index' => [Role::Manager, Role::OfficeManager],
        'my-sales.index' => [Role::Manager, Role::OfficeManager, Role::Sales],
        'reports.index' => [Role::Manager, Role::OfficeManager],
        // Row 3, and row 4: closing and opening are the manager's (D-085).
        'approvals.index' => [Role::Manager, Role::OfficeManager],
        'periods.index' => [Role::Manager],
        'data.index' => [Role::Manager, Role::OfficeManager],
        'data.backup' => [Role::Manager],
        'trash.index' => [Role::Manager, Role::OfficeManager],
        'users.index' => [Role::Manager],
        // The trail names people and what they did, so it opens for
        // whoever decides who the people are (P12.2).
        'audit.index' => [Role::Manager],
        'settings.index' => [Role::Manager],
        'account.index' => [Role::Manager, Role::OfficeManager, Role::Sales],
    ];
}

test('every screen opens for the roles §4 gives it, and refuses the rest', function () {
    $this->seed(ExpenseCategorySeeder::class);

    foreach (screens() as $route => $allowed) {
        foreach (Role::cases() as $role) {
            $user = User::factory()->role($role)->create();

            $response = $this->actingAs($user)->get(route($route));

            expect($response->getStatusCode())->toBe(
                in_array($role, $allowed, true) ? 200 : 403,
                "{$role->value} → {$route}",
            );
        }
    }
});

test('an account that was switched off is turned away from every screen', function () {
    $user = User::factory()->inactive()->create();

    foreach (['dashboard', 'users.index', 'settings.index'] as $route) {
        $this->actingAs($user)->get(route($route))->assertForbidden();
    }
});

test('the sidebar offers exactly what the person may open', function () {
    foreach (Role::cases() as $role) {
        $this->actingAs(User::factory()->role($role)->create());

        $keys = array_column(Navigation::items(), 'key');

        foreach (Navigation::all() as $item) {
            // Every destination in the map is one of the screens above,
            // so the sidebar's answer can be held against the door's.
            $allowed = in_array($role, screens()[$item['route']], true);

            expect(in_array($item['key'], $keys, true))
                ->toBe($allowed, "{$role->value} → {$item['key']}");
        }
    }
});

test('the salesperson lands on their own screen and the others on the dashboard', function () {
    /*
    | The salesperson's landing moved the day P12.6 registered the clients
    | screen, and it moved by itself: Navigation::landing is "the first
    | destination they may open", and until that screen existed the first
    | one was their own account page (D-073).
    */
    $this->actingAs(User::factory()->sales()->create())
        ->get('/')
        ->assertRedirect(route('clients.index'));

    $this->actingAs(User::factory()->officeManager()->create())
        ->get('/')
        ->assertRedirect(route('dashboard'));

    $this->actingAs(User::factory()->manager()->create())
        ->get('/')
        ->assertRedirect(route('dashboard'));
});

test('the backup card is drawn for whoever may take the backup out', function () {
    $this->actingAs(User::factory()->manager()->create())
        ->get(route('data.index'))
        ->assertOk()
        ->assertSee(__('exports.backup.title'));

    // The office manager imports and does not export the database: row 10 is
    // two abilities, and this is the one they do not have.
    $this->actingAs(User::factory()->officeManager()->create())
        ->get(route('data.index'))
        ->assertOk()
        ->assertSee(__('imports.title'))
        ->assertDontSee(__('exports.backup.title'));
});

test('the salesperson does not carry the company’s figures in the top bar', function () {
    // The bell counts categories over their limit and the tray hands
    // over a file of figures; both are the financial reports in the
    // corner of every screen, so neither is drawn for a role that may
    // not open one.
    $this->actingAs(User::factory()->sales()->create())
        ->get(route('account.index'))
        ->assertOk()
        ->assertDontSee(__('exports.tray.title'))
        ->assertDontSee(__('limits.bell.clear'));

    $this->actingAs(User::factory()->officeManager()->create())
        ->get(route('account.index'))
        ->assertOk()
        ->assertSee(__('exports.tray.title'))
        ->assertSee(__('limits.bell.clear'));
});

test('the account screen is reachable from the menu by everybody', function () {
    foreach (Role::cases() as $role) {
        $this->actingAs(User::factory()->role($role)->create())
            ->get(route('account.index'))
            ->assertOk()
            ->assertSee(__('account.title'));
    }
});
