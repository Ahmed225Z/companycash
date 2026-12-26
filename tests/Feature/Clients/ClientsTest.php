<?php

use App\Domain\Clients\Actions\CreateClient;
use App\Domain\Clients\Actions\DeleteClientSource;
use App\Domain\Clients\Actions\UpdateClient;
use App\Domain\Clients\Enums\ClientStatus;
use App\Domain\Clients\Exceptions\ClientException;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientSource;
use App\Livewire\Clients\Form;
use App\Livewire\Clients\Sources;
use App\Livewire\Clients\Table;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P12.6 — the clients, and who may see which of them
|--------------------------------------------------------------------------
|
| §5 of the specification asks for the client list with duplicates
| prevented "by mobile/name", and the acceptance criterion for this phase
| is the other half of row 5 of §4: "a CRUD screen for each one with the
| permissions of §4, and the salesperson adds a client and edits only
| their own".
|
| Those two sentences are what this file holds against the system. The
| duplicate is tested from both directions the document names — the same
| number, and the same client written once as a person and once as their
| company — and the salesperson's half is tested as a query and not as a
| hidden column: a list that fetched everything and drew some of it is one
| request away from a colleague's client list.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-07 10:00:00');

    $this->manager = User::factory()->manager()->create(['name' => 'المدير']);
    $this->officeManager = User::factory()->officeManager()->create(['name' => 'الأوفيس مانجر']);
    $this->sales = User::factory()->sales()->create(['name' => 'سيلز أول']);
    $this->other = User::factory()->sales()->create(['name' => 'سيلز تاني']);
});

afterEach(function () {
    Carbon::setTestNow();
});

test('a client is stored with its mobile as digits and its state live', function () {
    $this->actingAs($this->manager);

    $client = app(CreateClient::class)->handle([
        'name' => 'عميل أ',
        'company' => 'شركة ألفا',
        'phone' => '0100 123 4567',
        'email' => 'alpha@example.com',
        'country' => 'مصر',
        'default_currency' => 'USD',
        'first_deal_at' => '2026-11-01',
    ]);

    expect($client->phone)->toBe('01001234567')
        ->and($client->status)->toBe(ClientStatus::Active)
        ->and($client->first_deal_at->toDateString())->toBe('2026-11-01')
        // A client the manager added names no salesperson until somebody
        // says who: nobody is an answer here.
        ->and($client->sales_user_id)->toBeNull();

    // And the trail has it, under the name the morph map gives.
    expect(DB::table('activity_logs')
        ->where('subject_type', 'client')
        ->where('subject_id', $client->getKey())
        ->where('action', 'created')
        ->exists())->toBeTrue();
});

test('the same client is refused twice, by number and by name', function () {
    $this->actingAs($this->manager);

    app(CreateClient::class)->handle([
        'name' => 'عميل أ',
        'company' => 'شركة أ',
        'phone' => '01001234567',
    ]);

    // The same number, written the way a person writes it.
    expect(fn () => app(CreateClient::class)->handle([
        'name' => 'حد تاني خالص',
        'phone' => '0100-123-4567',
    ]))->toThrow(ClientException::class);

    // The same name, with different spacing and case.
    expect(fn () => app(CreateClient::class)->handle([
        'name' => '  عميل   أ ',
    ]))->toThrow(ClientException::class);

    /*
    | And §5's own example: the client already on the list as the company
    | "شركة أ", entered again as the person "شركة أ". One client written
    | down twice, which no unique index can see.
    */
    expect(fn () => app(CreateClient::class)->handle([
        'name' => 'شركة أ',
    ]))->toThrow(ClientException::class);

    expect(Client::count())->toBe(1);
});

test('two people at one company are two clients, not a duplicate', function () {
    $this->actingAs($this->manager);

    app(CreateClient::class)->handle(['name' => 'أحمد', 'company' => 'شركة بيتا', 'phone' => '01111111111']);
    app(CreateClient::class)->handle(['name' => 'منى', 'company' => 'شركة بيتا', 'phone' => '01222222222']);

    // Refusing the second would be refusing a fact: a company with two
    // contacts is two rows (D-078).
    expect(Client::count())->toBe(2);
});

test('a salesperson reads their own clients and nobody else’s', function () {
    $mine = Client::factory()->of($this->sales)->create(['name' => 'عميلي']);
    $theirs = Client::factory()->of($this->other)->create(['name' => 'عميل غيري']);
    $nobodys = Client::factory()->create(['name' => 'عميل بلا سيلز']);

    Livewire::actingAs($this->sales)
        ->test(Table::class)
        ->assertSee('عميلي')
        ->assertDontSee('عميل غيري')
        ->assertDontSee('عميل بلا سيلز')
        ->assertSee(__('clients.mine_only'));

    // The manager reads the whole list.
    Livewire::actingAs($this->manager)
        ->test(Table::class)
        ->assertSee('عميلي')
        ->assertSee('عميل غيري')
        ->assertSee('عميل بلا سيلز');

    // And the policy answers the same question per row, so a row that is
    // not on the screen cannot be opened from one either.
    expect($this->sales->can('update', $mine))->toBeTrue()
        ->and($this->sales->can('update', $theirs))->toBeFalse()
        ->and($this->sales->can('update', $nobodys))->toBeFalse()
        ->and($this->manager->can('update', $theirs))->toBeTrue()
        ->and($this->officeManager->can('update', $theirs))->toBeTrue();
});

test('a salesperson adds a client, and the client is theirs', function () {
    Livewire::actingAs($this->sales)
        ->test(Form::class)
        ->call('create')
        ->set('name', 'عميل من السيلز')
        ->set('phone', '01033334444')
        ->call('save')
        ->assertHasNoErrors();

    $client = Client::query()->where('name', 'عميل من السيلز')->sole();

    // Theirs the moment it exists, or they would lose it on save (§4).
    expect($client->sales_user_id)->toBe($this->sales->getKey());

    // And they cannot hand it to a colleague, whatever the request says.
    app(UpdateClient::class)->handle($client, ['sales_user_id' => $this->other->getKey()]);

    expect($client->fresh()->sales_user_id)->toBe($this->sales->getKey());
});

test('the duplicate comes back on the name rather than as a toast', function () {
    Client::factory()->create(['name' => 'عميل موجود', 'company' => null, 'phone' => '01055556666']);

    Livewire::actingAs($this->manager)
        ->test(Form::class)
        ->call('create')
        ->set('name', 'عميل موجود')
        ->call('save')
        ->assertHasErrors('name');

    expect(Client::count())->toBe(1);
});

test('the manager moves a client to another salesperson and deletes one', function () {
    $client = Client::factory()->of($this->other)->create(['name' => 'عميل بيتنقل']);

    Livewire::actingAs($this->manager)
        ->test(Form::class)
        ->call('edit', $client->getKey())
        ->set('sales_user_id', (string) $this->sales->getKey())
        ->set('status', ClientStatus::Stopped->value)
        ->call('save')
        ->assertHasNoErrors();

    expect($client->fresh()->sales_user_id)->toBe($this->sales->getKey())
        ->and($client->fresh()->status)->toBe(ClientStatus::Stopped);

    // The row the matrix gives the salesperson is "add and edit", so the
    // delete is the other two roles'.
    expect($this->sales->can('delete', $client))->toBeFalse()
        ->and($this->manager->can('delete', $client))->toBeTrue();

    Livewire::actingAs($this->manager)
        ->test(Table::class)
        ->call('remove', $client->getKey());

    expect(Client::query()->whereKey($client->getKey())->exists())->toBeFalse();
});

test('the salesperson is refused a delete behind the screen as well', function () {
    $mine = Client::factory()->of($this->sales)->create();

    Livewire::actingAs($this->sales)
        ->test(Table::class)
        ->call('remove', $mine->getKey())
        ->assertForbidden();

    expect(Client::query()->whereKey($mine->getKey())->exists())->toBeTrue();
});

test('the list is narrowed by a word and by a state', function () {
    Client::factory()->create(['name' => 'ألفا', 'company' => 'شركة ألفا', 'phone' => '01099998888']);
    Client::factory()->stopped()->create(['name' => 'بيتا', 'company' => 'شركة بيتا', 'phone' => '01077776666']);

    Livewire::actingAs($this->manager)
        ->test(Table::class)
        ->set('search', 'بيتا')
        ->assertSee('بيتا')
        ->assertDontSee('ألفا')
        // A mobile typed the way a person writes it still finds the row.
        ->set('search', '0109 999 8888')
        ->assertSee('ألفا')
        ->set('search', '')
        ->set('status', ClientStatus::Stopped->value)
        ->assertSee('بيتا')
        ->assertDontSee('ألفا');
});

test('a source with clients behind it is refused rather than deleted', function () {
    $this->actingAs($this->manager);

    $facebook = ClientSource::query()->where('slug', 'facebook')->firstOrFail();
    $linkedin = ClientSource::query()->where('slug', 'linkedin')->firstOrFail();

    Client::factory()->from($facebook)->count(2)->create();

    expect(fn () => app(DeleteClientSource::class)->handle($facebook))
        ->toThrow(ClientException::class)
        ->and(ClientSource::query()->whereKey($facebook->getKey())->exists())->toBeTrue();

    // One nobody came from simply goes.
    app(DeleteClientSource::class)->handle($linkedin);

    expect(ClientSource::query()->whereKey($linkedin->getKey())->exists())->toBeFalse();
});

test('the sources card says how many clients each channel brought in', function () {
    $facebook = ClientSource::query()->where('slug', 'facebook')->firstOrFail();

    Client::factory()->from($facebook)->count(3)->create();

    Livewire::actingAs($this->manager)
        ->test(Sources::class)
        ->assertSee($facebook->name)
        // The channel with nothing behind it says so rather than showing
        // a zero that reads like a figure.
        ->assertSee(__('clients.sources.no_clients'));
});

test('the card adds a channel and switches one off', function () {
    Livewire::actingAs($this->manager)
        ->test(Sources::class)
        ->call('create')
        ->set('name_ar', 'تيك توك')
        ->set('name_en', 'TikTok')
        ->call('save')
        ->assertHasNoErrors();

    $added = ClientSource::query()->where('name_en', 'TikTok')->sole();

    expect($added->slug)->toBe('tiktok')
        ->and($added->is_active)->toBeTrue();

    Livewire::actingAs($this->manager)
        ->test(Sources::class)
        ->call('edit', $added->getKey())
        ->set('is_active', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($added->fresh()->is_active)->toBeFalse()
        // Off the client form's choices, and still shown on a client who
        // came from it — the same reading as a switched-off account.
        ->and(ClientSource::options())->not->toHaveKey($added->getKey())
        ->and(ClientSource::options($added))->toHaveKey($added->getKey());
});

test('no two controls on the clients screen answer to the same id', function () {
    /*
    | The table and the drawer are on one page and both carry a status, so
    | this is the same guard the expenses screen grew after the account id
    | collided there (D-077).
    */
    Client::factory()->count(3)->create();

    $html = $this->actingAs($this->manager)
        ->get(route('clients.index'))
        ->assertOk()
        ->getContent();

    preg_match_all('/\sid="([^"]+)"/', $html, $matches);

    $duplicated = array_keys(array_filter(
        array_count_values($matches[1]),
        fn (int $count) => $count > 1,
    ));

    expect($duplicated)->toBe([]);
});

test('the screen is behind the login', function () {
    $this->get(route('clients.index'))->assertRedirect(route('login'));
});
