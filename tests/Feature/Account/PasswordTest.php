<?php

use App\Livewire\Account\Password;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

/*
| P12.15 — §13's password changed by the person themselves, and a session
| that ends when nobody is using it.
*/

beforeEach(function () {
    app()->setLocale('ar');

    $this->user = User::factory()->sales()->create(['password' => 'Old-secret-12']);
    $this->actingAs($this->user);
});

function changePassword(string $current, string $new, ?string $again = null)
{
    return Livewire::test(Password::class)
        ->set('current', $current)
        ->set('password', $new)
        ->set('password_confirmation', $again ?? $new)
        ->call('save');
}

test('anybody changes their own password, and the trail says so without saying what it is', function () {
    $this->get(route('account.index'))->assertOk()->assertSeeLivewire(Password::class);

    changePassword('Old-secret-12', 'New-secret-34')
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->assertSet('password', '');

    expect(Hash::check('New-secret-34', $this->user->fresh()->password))->toBeTrue()
        ->and(DB::table('activity_logs')->latest('id')->value('new_values'))->not->toContain('secret');
});

test('it is refused without the current one, when weak, unconfirmed or unchanged', function () {
    changePassword('wrong', 'New-secret-34')->assertHasErrors('current');
    changePassword('Old-secret-12', 'weakpassword')->assertHasErrors('password');
    changePassword('Old-secret-12', 'New-secret-34', 'other')->assertHasErrors('password');
    changePassword('Old-secret-12', 'Old-secret-12')->assertHasErrors('password');

    expect(Hash::check('Old-secret-12', $this->user->fresh()->password))->toBeTrue();
});

test('guessing the current one is counted', function () {
    foreach (range(1, 5) as $guess) {
        changePassword('wrong-'.$guess, 'New-secret-34');
    }

    changePassword('Old-secret-12', 'New-secret-34')->assertHasErrors('current');
});

test('every other session of that account ends, and nobody else\'s', function () {
    config(['session.driver' => 'database']);

    $row = fn (string $id, int $user) => ['id' => $id, 'user_id' => $user, 'payload' => '', 'last_activity' => time()];

    DB::table('sessions')->insert([
        $row('elsewhere', $this->user->getKey()),
        $row('somebody', User::factory()->create()->getKey()),
    ]);

    changePassword('Old-secret-12', 'New-secret-34')->assertHasNoErrors();

    expect(DB::table('sessions')->pluck('id')->all())->toContain('somebody')->not->toContain('elsewhere');
});

test('a session lasts two idle hours, and no cookie signs a browser back in after it', function () {
    expect((require config_path('session.php'))['lifetime'])->toBe(120);

    auth()->logout();

    $response = $this->post(route('login'), [
        'email' => $this->user->email,
        'password' => 'Old-secret-12',
        'remember' => '1',
    ]);

    $this->assertAuthenticatedAs($this->user);

    expect(collect($response->headers->getCookies())->filter(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_')))
        ->toBeEmpty();
});
