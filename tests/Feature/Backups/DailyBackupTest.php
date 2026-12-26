<?php

use App\Backups\Vault;
use App\Domain\Expenses\Models\Expense;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/*
| P12.15 — §13's daily backup, beside the one somebody asks for.
*/

beforeEach(function () {
    Storage::fake('local');
    app()->setLocale('ar');
});

afterEach(fn () => Carbon::setTestNow());

test('the schedule takes a backup every day', function () {
    // The schedule is filled in when the console starts, which only the
    // first test of a run would otherwise do by itself.
    Artisan::all();

    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'backup:daily'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 2 * * *');
});

test('it is the whole file the button downloads', function () {
    Expense::factory()->create(['beneficiary' => 'مورّد النسخة']);

    $this->artisan('backup:daily')->assertSuccessful();

    $vault = app(Vault::class);
    [$file] = $vault->files();

    $document = json_decode($vault->disk()->get($vault->path($file['name'])), true, flags: JSON_THROW_ON_ERROR);

    expect($document['expenses'][0]['beneficiary'])->toBe('مورّد النسخة')
        ->and($document)->toHaveKeys(['accounts', 'income_entries', 'settings_history']);
});

test('the oldest go once there are more than are kept, and nothing else is touched', function () {
    config(['backups.keep' => 2]);
    Storage::disk('local')->put('backups/by-hand.json', '{}');

    foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $day) {
        Carbon::setTestNow($day.' 02:00:00');
        $this->artisan('backup:daily');
    }

    expect(array_column(app(Vault::class)->files(), 'name'))->toBe([
        'companycash-backup-20261203-020000.json',
        'companycash-backup-20261202-020000.json',
    ]);

    Storage::disk('local')->assertExists('backups/by-hand.json');
});

test('the manager downloads one from the data screen, and nobody else does', function () {
    $this->artisan('backup:daily');
    [$file] = app(Vault::class)->files();
    $link = route('data.backups.show', $file['name']);

    $this->actingAs(User::factory()->officeManager()->create());
    $this->get($link)->assertForbidden();
    $this->get(route('data.index'))->assertOk()->assertDontSee($link);

    $this->actingAs(User::factory()->manager()->create());
    $this->get(route('data.index'))->assertOk()->assertSee($link);
    $this->get($link)->assertOk()->assertDownload($file['name']);
    $this->get(route('data.backups.show', 'by-hand.json'))->assertNotFound();
});
