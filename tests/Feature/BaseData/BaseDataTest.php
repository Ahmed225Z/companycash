<?php

use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\ClientSource;
use App\Domain\Organization\Models\Department;
use App\Domain\Treasury\Actions\RecordExchangeRate;
use App\Domain\Treasury\Models\ExchangeRate;
use App\Livewire\Catalog\CostTypes;
use App\Livewire\Catalog\Services;
use App\Livewire\Treasury\Rates;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P12.6 — the base data of the income module
|--------------------------------------------------------------------------
|
| §5 names five lists. Four of them are here — the services, the kinds of
| direct cost, the channels clients come from, and the exchange rates —
| and the clients themselves are the file beside this one.
|
| The rows arrive with the schema rather than with a seeder, like the
| departments and the accounts before them, so the first thing this file
| checks is that the lists the specification writes out are the lists the
| database holds. The rest is the two rules that are easy to get wrong:
| the pairing of a cost type with its services (§5), and the tax rate
| being row 8 of the matrix inside a screen that is row 5's (D-078).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-07 10:00:00');

    $this->manager = User::factory()->manager()->create();
    $this->officeManager = User::factory()->officeManager()->create();
});

afterEach(function () {
    Carbon::setTestNow();
});

test('the six services arrive with the schema, each on the team that delivers it', function () {
    $services = Service::query()->with('department')->ordered()->get();

    expect($services->pluck('code')->all())
        ->toBe(['development', 'smm', 'sem', 'hosting', 'identity', 'media-production'])
        ->and($services->pluck('department.slug')->all())
        ->toBe(['programming', 'social-media', 'google-ads', 'hosting', 'branding', 'photography'])
        // Zero until somebody sets it, which is what §6-أ says every
        // service is.
        ->and($services->map(fn (Service $service) => (float) $service->taxOnRevenueOn())->all())
        ->toBe([0.0, 0.0, 0.0, 0.0, 0.0, 0.0])
        ->and($services->where('is_active', true))->toHaveCount(6);
});

test('the seven kinds of direct cost arrive tied to the services §5 ties them to', function () {
    $types = DirectCostType::query()->with('services')->ordered()->get();

    expect($types->pluck('slug')->all())->toBe([
        'ad-spend', 'domain', 'client-hosting', 'external-photography',
        'freelancer', 'client-printing', 'other',
    ]);

    $of = fn (string $slug) => $types->firstWhere('slug', $slug)->services->pluck('code')->sort()->values()->all();

    expect($of('ad-spend'))->toBe(['sem', 'smm'])
        ->and($of('domain'))->toBe(['hosting'])
        ->and($of('freelancer'))->toBe(['development', 'identity'])
        ->and($of('client-printing'))->toBe(['identity'])
        // The row that means "something nobody listed" is tied to
        // nothing, which is how it ends up offered everywhere.
        ->and($of('other'))->toBe([]);
});

test('a service is offered the types that belong to it, and always the open one', function () {
    $smm = Service::query()->where('code', 'smm')->firstOrFail();
    $hosting = Service::query()->where('code', 'hosting')->firstOrFail();

    $offered = fn (Service $service) => DirectCostType::query()
        ->forService($service->getKey())
        ->ordered()
        ->pluck('slug')
        ->all();

    expect($offered($smm))->toBe(['ad-spend', 'other'])
        ->and($offered($hosting))->toBe(['domain', 'client-hosting', 'other']);
});

test('the eight channels clients come from arrive with the schema', function () {
    expect(ClientSource::query()->ordered()->pluck('slug')->all())->toBe([
        'facebook', 'google', 'linkedin', 'yellow-pages',
        'referral', 'network', 'website', 'other',
    ]);
});

test('the tax rate is the manager’s, and the office manager’s save cannot move it', function () {
    $smm = Service::query()->where('code', 'smm')->firstOrFail();

    // Row 8 of §4: the settings, the taxes and the categories. The
    // office manager has the screen (row 5) and not this field.
    Livewire::actingAs($this->officeManager)
        ->test(Services::class)
        ->call('edit', $smm->getKey())
        ->set('name_ar', 'سوشيال ميديا وإعلانات')
        ->set('tax_on_revenue_rate', '14')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) $smm->fresh()->taxOnRevenueOn())->toBe(0.0)
        // And the rest of the row did save: the field is refused, not the
        // form.
        ->and($smm->fresh()->name_ar)->toBe('سوشيال ميديا وإعلانات');

    Livewire::actingAs($this->manager)
        ->test(Services::class)
        ->call('edit', $smm->getKey())
        ->set('tax_on_revenue_rate', '5.5')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) $smm->fresh()->taxOnRevenueOn())->toBe(5.5);
});

test('the card adds a service on a department and switches one off', function () {
    $department = Department::query()->where('slug', 'hosting')->firstOrFail();

    Livewire::actingAs($this->manager)
        ->test(Services::class)
        ->call('create')
        ->set('name_ar', 'دعم فني')
        ->set('name_en', 'Support')
        ->set('department_id', (string) $department->getKey())
        ->set('tax_on_revenue_rate', '0')
        ->call('save')
        ->assertHasNoErrors();

    $added = Service::query()->where('name_en', 'Support')->sole();

    expect($added->code)->toBe('support')
        ->and($added->department_id)->toBe($department->getKey())
        ->and($added->is_active)->toBeTrue();

    Livewire::actingAs($this->manager)
        ->test(Services::class)
        ->call('edit', $added->getKey())
        ->set('is_active', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($added->fresh()->is_active)->toBeFalse()
        ->and(Service::options())->not->toHaveKey($added->getKey())
        ->and(Service::options($added))->toHaveKey($added->getKey());
});

test('a cost type is saved with the services it is offered on', function () {
    $smm = Service::query()->where('code', 'smm')->firstOrFail();
    $sem = Service::query()->where('code', 'sem')->firstOrFail();

    Livewire::actingAs($this->officeManager)
        ->test(CostTypes::class)
        ->call('create')
        ->set('name_ar', 'أدوات تحليل للعميل')
        ->set('name_en', 'Client analytics tools')
        ->set('services', [(string) $smm->getKey(), (string) $sem->getKey()])
        ->call('save')
        ->assertHasNoErrors();

    $added = DirectCostType::query()->where('name_en', 'Client analytics tools')->sole();

    expect($added->services->pluck('code')->sort()->values()->all())->toBe(['sem', 'smm']);

    // Edited down to one service: the links are the pairing, so the
    // screen says what it is and not only what it gained.
    Livewire::actingAs($this->officeManager)
        ->test(CostTypes::class)
        ->call('edit', $added->getKey())
        ->set('services', [(string) $sem->getKey()])
        ->call('save')
        ->assertHasNoErrors();

    expect($added->fresh()->services->pluck('code')->all())->toBe(['sem']);

    Livewire::actingAs($this->officeManager)
        ->test(CostTypes::class)
        ->call('remove', $added->getKey());

    expect(DirectCostType::query()->whereKey($added->getKey())->exists())->toBeFalse()
        ->and(DB::table('direct_cost_type_service')
            ->where('direct_cost_type_id', $added->getKey())->exists())->toBeFalse();
});

test('a rate is one row per currency per day, and the second entry corrects it', function () {
    $this->actingAs($this->manager);

    app(RecordExchangeRate::class)->handle('USD', '48.5000', '2026-12-07');
    app(RecordExchangeRate::class)->handle('USD', '48.9000', '2026-12-07');

    expect(ExchangeRate::query()->where('currency', 'USD')->count())->toBe(1)
        ->and((float) ExchangeRate::query()->where('currency', 'USD')->sole()->rate)->toBe(48.9);
});

test('the rate offered is the last one on or before the day being recorded', function () {
    $this->actingAs($this->manager);

    app(RecordExchangeRate::class)->handle('USD', '47.0000', '2026-11-01');
    app(RecordExchangeRate::class)->handle('USD', '48.9000', '2026-12-07');

    // §5: "the rate is typed into the movement by hand, with the last
    // recorded rate offered" — and a movement entered for last month is
    // offered last month's dollar, not today's.
    expect((float) ExchangeRate::latestFor('USD', '2026-12-07')->rate)->toBe(48.9)
        ->and((float) ExchangeRate::latestFor('USD', '2026-11-15')->rate)->toBe(47.0)
        ->and(ExchangeRate::latestFor('USD', '2026-10-01'))->toBeNull()
        ->and(ExchangeRate::latestFor('SAR'))->toBeNull();
});

test('the pound is not a currency a rate is recorded for', function () {
    // Everything is already counted in it (§2 principle 6), so a rate of
    // one against itself is a row that can only ever be wrong.
    expect(ExchangeRate::currencies())->not->toHaveKey(ExchangeRate::base())
        ->and(ExchangeRate::base())->toBe('EGP');

    Livewire::actingAs($this->manager)
        ->test(Rates::class)
        ->call('create')
        ->set('currency', 'EGP')
        ->set('rate', '1')
        ->call('save')
        ->assertHasErrors('currency');
});

test('the card records a rate, corrects it and deletes it', function () {
    Livewire::actingAs($this->manager)
        ->test(Rates::class)
        ->call('create')
        ->set('currency', 'USD')
        ->set('rate', '48.5')
        ->set('rate_date', '2026-12-07')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('USD');

    $rate = ExchangeRate::query()->where('currency', 'USD')->sole();

    Livewire::actingAs($this->manager)
        ->test(Rates::class)
        ->call('edit', $rate->getKey())
        ->set('rate', '49')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) $rate->fresh()->rate)->toBe(49.0)
        ->and(ExchangeRate::count())->toBe(1);

    Livewire::actingAs($this->manager)
        ->test(Rates::class)
        ->call('remove', $rate->getKey());

    expect(ExchangeRate::count())->toBe(0);
});

test('a rate of nothing is refused', function () {
    Livewire::actingAs($this->manager)
        ->test(Rates::class)
        ->call('create')
        ->set('currency', 'USD')
        ->set('rate', '0')
        ->call('save')
        ->assertHasErrors('rate');
});

test('no two controls on the base data screen answer to the same id', function () {
    $html = $this->actingAs($this->manager)
        ->get(route('base-data.index'))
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
    $this->get(route('base-data.index'))->assertRedirect(route('login'));
});
