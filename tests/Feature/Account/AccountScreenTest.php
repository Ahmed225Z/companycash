<?php

use App\Domain\Access\Enums\Role;
use App\Models\User;

/*
| P12.1 — the person's own screen.
|
| It exists because row 8 made the settings the manager's alone, and the
| one card on that screen which was never a system setting — the language
| this browser reads in — belongs to whoever is reading it. It is also the
| answer to a salesperson signing in before the clients and the commission
| have screens: they land here, and it says what their role may do rather
| than showing them an empty page (D-073).
*/

test('the screen says who you are and what your role may do', function () {
    $user = User::factory()->officeManager()->create(['name' => 'Mona Saleh']);

    $page = $this->actingAs($user)->get(route('account.index'))->assertOk();

    $page->assertSee($user->name)
        ->assertSee($user->email)
        ->assertSee(Role::OfficeManager->label())
        ->assertSee(Role::OfficeManager->description());

    foreach (Role::OfficeManager->abilities() as $ability) {
        $page->assertSee($ability->label());
    }
});

test('it says nothing about abilities the role does not have', function () {
    $this->actingAs(User::factory()->sales()->create())
        ->get(route('account.index'))
        ->assertOk()
        ->assertSee(__('enums.ability.reports_sales_own'))
        ->assertDontSee(__('enums.ability.settings_manage'))
        ->assertDontSee(__('enums.ability.data_backup'));
});

test('the office manager is told how far back they may edit', function () {
    $this->actingAs(User::factory()->officeManager()->create())
        ->get(route('account.index'))
        ->assertOk()
        ->assertSee(__('account.abilities.window', ['days' => 30]));

    // The manager has no window, so there is no sentence about one.
    $this->actingAs(User::factory()->manager()->create())
        ->get(route('account.index'))
        ->assertOk()
        ->assertDontSee(__('account.abilities.window', ['days' => 30]));
});

test('the language card is here now, and not on the settings screen', function () {
    $this->actingAs(User::factory()->manager()->create())
        ->get(route('account.index'))
        ->assertOk()
        ->assertSee(__('account.preferences.language'));

    $this->actingAs(User::factory()->manager()->create())
        ->get(route('settings.index'))
        ->assertOk()
        ->assertDontSee(__('account.preferences.language'));
});

test('an account with no role is told so rather than shown an empty screen', function () {
    $this->actingAs(User::factory()->roleless()->create())
        ->get(route('account.index'))
        ->assertOk()
        ->assertSee(__('account.abilities.none'));
});
