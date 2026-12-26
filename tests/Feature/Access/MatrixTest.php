<?php

use App\Domain\Access\Enums\Ability;
use App\Domain\Access\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/*
| P12.1 — the permission matrix, held against §4 of the specification.
|
| The table in the document is written out below as data, one row per
| line, in the document's own order. That is the point of this file: the
| matrix in App\Domain\Access\Enums\Role is the only copy the system runs
| on, and this is the only copy the document is read into — if the two
| ever disagree, the disagreement is a failing test and not a screen
| somebody notices months later.
|
| The four cells that are narrower rather than absent ("movements of the
| last 30 days", "lock only", "their own clients", "their own commission")
| are two abilities each, so a row of ticks here is still a yes or a no.
*/

/**
 * §4, as the document has it: ability => the roles that hold it.
 *
 * @return array<string, list<Role>>
 */
function matrix(): array
{
    return [
        // Row 1 — record income and expenses.
        Ability::RecordEntry->value => [Role::Manager, Role::OfficeManager],
        // Row 2 — edit or delete a movement (the office manager inside a window).
        Ability::ModifyEntry->value => [Role::Manager, Role::OfficeManager],
        // Row 3 — review and approve.
        Ability::ApproveEntry->value => [Role::Manager, Role::OfficeManager],
        // Row 4 — close a month, and open one again.
        Ability::LockPeriod->value => [Role::Manager],
        Ability::UnlockPeriod->value => [Role::Manager],
        // Row 5 — the clients and the services, and "their own clients".
        Ability::ManageClients->value => [Role::Manager, Role::OfficeManager],
        Ability::ManageOwnClients->value => [Role::Manager, Role::OfficeManager, Role::Sales],
        // Row 6 — the full financial reports.
        Ability::ReadFinancialReports->value => [Role::Manager, Role::OfficeManager],
        // Row 7 — the sales reports, and "their own clients and commission".
        Ability::ReadSalesReports->value => [Role::Manager, Role::OfficeManager],
        Ability::ReadOwnSalesReports->value => [Role::Manager, Role::OfficeManager, Role::Sales],
        // Row 8 — the settings, the taxes and the categories.
        Ability::ManageSettings->value => [Role::Manager],
        // Row 9 — the accounts and their permissions.
        Ability::ManageUsers->value => [Role::Manager],
        // Row 10 — import, and the backup.
        Ability::ImportData->value => [Role::Manager, Role::OfficeManager],
        Ability::BackupData->value => [Role::Manager],
        // §9 — the month's payroll sheet.
        Ability::ManagePayroll->value => [Role::Manager, Role::OfficeManager],
    ];
}

test('every cell of the matrix in §4 is the cell the system runs on', function () {
    foreach (matrix() as $ability => $roles) {
        foreach (Role::cases() as $role) {
            $expected = in_array($role, $roles, true);

            expect($role->allows(Ability::from($ability)))->toBe(
                $expected,
                "{$role->value} / {$ability}",
            );
        }
    }
});

test('the matrix covers every ability the system defines', function () {
    // A new ability with no row here is an ability nobody decided about.
    expect(array_keys(matrix()))
        ->toBe(array_map(fn (Ability $ability) => $ability->value, Ability::cases()));
});

test('the manager is every ability there is', function () {
    expect(Role::Manager->abilities())->toBe(Ability::cases());
});

test('the salesperson has two abilities and they are both their own', function () {
    expect(Role::Sales->abilities())->toBe([
        Ability::ManageOwnClients,
        Ability::ReadOwnSalesReports,
    ]);
});

test('the office manager edits inside a window and the manager does not have one', function () {
    expect(Role::Manager->modifyWindowDays())->toBeNull()
        ->and(Role::OfficeManager->modifyWindowDays())->toBe(30)
        ->and(Role::OFFICE_MANAGER_WINDOW_DAYS)->toBe(30);
});

test('an account with no role can do nothing at all', function () {
    $user = User::factory()->roleless()->create();

    foreach (Ability::cases() as $ability) {
        expect($user->allows($ability))->toBeFalse($ability->value);
    }
});

test('an account that is switched off can do nothing, whatever its role', function () {
    $user = User::factory()->inactive()->create();

    expect($user->role)->toBe(Role::Manager);

    foreach (Ability::cases() as $ability) {
        expect($user->allows($ability))->toBeFalse($ability->value);
    }
});

test('each ability is a gate, asking the account the same question', function () {
    $officeManager = User::factory()->officeManager()->create();

    foreach (Ability::cases() as $ability) {
        expect(Gate::forUser($officeManager)->allows($ability->value))
            ->toBe($officeManager->allows($ability), $ability->value);
    }
});

test('every ability is named in both languages', function () {
    foreach (Ability::cases() as $ability) {
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);

            expect($ability->label())->not->toContain('enums.ability');
        }
    }

    foreach (Role::cases() as $role) {
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);

            expect($role->label())->not->toContain('enums.role')
                ->and($role->description())->not->toContain('enums.role_description');
        }
    }
});
