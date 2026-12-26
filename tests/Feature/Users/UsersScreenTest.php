<?php

use App\Domain\Access\Enums\Ability;
use App\Domain\Access\Enums\Role;
use App\Livewire\Users\Form;
use App\Livewire\Users\Table;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

/*
| P12.1 — the accounts screen: row 9 of the matrix, and the only screen
| that can change who reaches every other one.
|
| Three of the tests here are about the two mistakes it refuses to make.
| They are not hypothetical: a manager demoting themselves, or switching
| off the one account that can hand permissions out, leaves an
| installation nobody can get back into — and both are a click away on
| this screen.
*/

beforeEach(function () {
    $this->manager = User::factory()->manager()->create();

    $this->actingAs($this->manager);
});

test('the screen names everybody and what their role is', function () {
    $officeManager = User::factory()->officeManager()->create(['name' => 'Mona Saleh']);

    $this->get(route('users.index'))
        ->assertOk()
        ->assertSee($officeManager->name)
        ->assertSee(Role::OfficeManager->label())
        // The three things each row offers, by name. Spelled out because
        // a key that does not exist renders as the key itself, and the
        // screen is the only place that shows it (this caught
        // `common.actions.edit` not existing).
        ->assertSee(__('common.actions.edit'))
        ->assertSee(__('users.actions.reset_password'))
        ->assertSee(__('users.actions.deactivate'))
        ->assertDontSee('common.actions');
});

test('the permission table on the screen is the matrix itself', function () {
    $page = $this->get(route('users.index'))->assertOk();

    foreach (Ability::cases() as $ability) {
        $page->assertSee($ability->label());
    }

    foreach (Role::cases() as $role) {
        $page->assertSee($role->label())
            ->assertSee($role->description());
    }
});

test('a manager adds an account with a role and a password', function () {
    Livewire::test(Form::class)
        ->call('create')
        ->set('name', 'Mona Saleh')
        ->set('email', 'mona@xtreme.local')
        ->set('role', Role::OfficeManager->value)
        ->set('password', 'Tahrir-2026!x')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('users-changed');

    $created = User::where('email', 'mona@xtreme.local')->firstOrFail();

    expect($created->role)->toBe(Role::OfficeManager)
        ->and($created->is_active)->toBeTrue()
        // Hashed by the model's cast, never stored as typed.
        ->and($created->password)->not->toBe('Tahrir-2026!x')
        ->and(Hash::check('Tahrir-2026!x', $created->password))->toBeTrue();

    // And the trail says an account was created, and what it may do.
    $line = DB::table('activity_logs')->where('subject_type', 'user')->latest('id')->first();

    expect($line->action)->toBe('created')
        ->and($line->new_values)->toContain('office_manager');
});

test('a weak password is refused, and so is an address somebody already has', function () {
    Livewire::test(Form::class)
        ->call('create')
        ->set('name', 'Mona Saleh')
        ->set('email', 'mona@xtreme.local')
        ->set('role', Role::OfficeManager->value)
        ->set('password', 'password')
        ->call('save')
        ->assertHasErrors('password');

    Livewire::test(Form::class)
        ->call('create')
        ->set('name', 'Somebody Else')
        ->set('email', $this->manager->email)
        ->set('role', Role::Sales->value)
        ->set('password', 'Tahrir-2026!x')
        ->call('save')
        ->assertHasErrors('email');
});

test('editing an account leaves its password alone', function () {
    $user = User::factory()->officeManager()->create();
    $before = $user->password;

    Livewire::test(Form::class)
        ->call('edit', $user->getKey())
        ->set('name', 'Mona S. Saleh')
        ->set('role', Role::Sales->value)
        ->call('save')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toBe('Mona S. Saleh')
        ->and($user->role)->toBe(Role::Sales)
        ->and($user->password)->toBe($before);
});

test('nobody changes their own role, and another manager has to', function () {
    // With a second manager in place, so this is about who is asking and
    // not about the system being left with nobody.
    User::factory()->manager()->create();

    $component = Livewire::test(Form::class)
        ->call('edit', $this->manager->getKey())
        ->set('role', Role::Sales->value)
        ->call('save')
        ->assertHasErrors('role');

    expect($component->errors()->get('role'))->toContain(__('users.errors.own_role'))
        ->and($this->manager->fresh()->role)->toBe(Role::Manager);
});

test('the last active manager is told to appoint another one first', function () {
    /*
     * Only a manager reaches this screen, so the only person who can
     * demote the last active manager is that manager — which is why this
     * refusal is read before the one about your own role, and why the
     * sentence says what to do rather than only that you cannot.
     */
    $component = Livewire::test(Form::class)
        ->call('edit', $this->manager->getKey())
        ->set('role', Role::OfficeManager->value)
        ->call('save')
        ->assertHasErrors('role');

    expect($component->errors()->get('role'))->toContain(__('users.errors.last_manager'))
        ->and($this->manager->fresh()->role)->toBe(Role::Manager);
});

test('the last active manager is not switched off either', function () {
    Livewire::test(Table::class)
        ->call('toggle', $this->manager->getKey())
        ->assertDispatched('toast');

    expect($this->manager->fresh()->is_active)->toBeTrue();
});

test('a second manager makes the first one demotable', function () {
    $second = User::factory()->manager()->create();

    Livewire::test(Form::class)
        ->call('edit', $second->getKey())
        ->set('role', Role::OfficeManager->value)
        ->call('save')
        ->assertHasNoErrors();

    expect($second->fresh()->role)->toBe(Role::OfficeManager);
});

test('switching an account off stops it signing in and leaves its work alone', function () {
    $officeManager = User::factory()->officeManager()->create();

    Livewire::test(Table::class)->call('toggle', $officeManager->getKey());

    $officeManager->refresh();

    expect($officeManager->is_active)->toBeFalse()
        // Still there, still the author of whatever it recorded.
        ->and(User::find($officeManager->getKey()))->not->toBeNull();

    Livewire::test(Table::class)->call('toggle', $officeManager->getKey());

    expect($officeManager->fresh()->is_active)->toBeTrue();
});

test('nobody switches their own account off', function () {
    // A second manager, so the refusal being read is the one about your
    // own account rather than the one about the last manager.
    User::factory()->manager()->create();

    Livewire::test(Table::class)
        ->call('toggle', $this->manager->getKey())
        ->assertDispatched('toast');

    expect($this->manager->fresh()->is_active)->toBeTrue();
});

test('a reset hands over a new password, once, and the old one stops working', function () {
    $user = User::factory()->officeManager()->create([
        'password' => Hash::make('old-password-here!A1'),
    ]);

    $component = Livewire::test(Table::class)
        ->call('resetPassword', $user->getKey())
        ->assertDispatched('dialog-open');

    $issued = $component->get('issued');

    expect($issued)->toBeString()
        ->and(strlen($issued))->toBeGreaterThanOrEqual(16)
        ->and(Hash::check($issued, $user->fresh()->password))->toBeTrue()
        ->and(Hash::check('old-password-here!A1', $user->fresh()->password))->toBeFalse();

    // The trail records that it happened and not what it was.
    $line = DB::table('activity_logs')->where('subject_type', 'user')->latest('id')->first();

    expect($line->new_values)->not->toContain($issued)
        ->and($line->old_values)->not->toContain($issued);

    // And closing the dialog is what forgets it.
    $component->call('forget');

    expect($component->get('issued'))->toBeNull();
});
