<?php

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\DatePreset;
use App\Livewire\Settings\Panel;
use App\Models\User;
use App\Reports\BrandMark;
use App\Support\CompanyMark;
use App\Support\Format;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| The settings screen.
|
| The first test here is the one that makes the screen safe to leave
| alone: four lists describe these ten settings — their defaults, their
| groups, their kinds and their names in two languages — and the screen
| is built from the first three. A setting added to one list and missed
| in another would be a field with no label, or a label with no field,
| and this is what refuses to let that happen.
|
| The rest is what a settings screen is for: a value typed here has to be
| the value the rest of the system reads, and a value that was never
| meant to be stored has to be refused. And the two settings that had no
| reader until this screen existed — the company's name and its mark —
| now have one, on the screens and on the printed report (D-068).
*/

beforeEach(function () {
    app()->setLocale('ar');

    $this->user = User::factory()->create();

    $this->actingAs($this->user);

    flushCaches();
    Settings::flush();
});

test('the four lists that describe a setting agree with each other', function () {
    $keys = array_keys(Settings::DEFAULTS);

    expect(array_keys(Settings::GROUPS))->toBe($keys)
        ->and(array_keys(Settings::KINDS))->toBe($keys);

    // Everything but the logo is a value somebody types or picks, and
    // every one of those says what may be stored in it.
    expect(array_keys(Settings::rules()))
        ->toBe(array_values(array_diff($keys, ['company_logo'])));

    // And both languages name every one of them.
    foreach (['ar', 'en'] as $locale) {
        foreach ($keys as $key) {
            expect(Lang::has('settings.fields.'.$key, $locale))->toBeTrue();
        }

        foreach (array_unique(array_values(Settings::GROUPS)) as $group) {
            expect(Lang::has('settings.groups.'.$group, $locale))->toBeTrue();
        }
    }
});

test('a currency is offered by its code, and by its name where it has one', function () {
    Livewire::test(Panel::class)
        ->assertSee('EGP — '.__('common.currency.EGP'))
        ->assertSee('USD — '.__('common.currency.USD'));

    // The English translations write an amount as "1,200.00 EGP", so
    // there the code is the name and saying it twice helps nobody.
    app()->setLocale('en');

    Livewire::test(Panel::class)
        ->assertSee('EGP')
        ->assertDontSee('EGP — EGP');
});

test('the screen draws every setting, in its own group', function () {
    $page = $this->get(route('settings.index'))->assertOk();

    foreach (Settings::DEFAULTS as $key => $default) {
        $page->assertSee(__('settings.fields.'.$key));
    }

    foreach (array_unique(array_values(Settings::GROUPS)) as $group) {
        $page->assertSee(__('settings.groups.'.$group));
    }
});

test('what is saved here is what the rest of the system reads', function () {
    Livewire::test(Panel::class)
        ->set('values.default_currency', 'USD')
        ->set('values.numerals', Format::ARABIC)
        ->set('values.warn_threshold_percent', 65)
        ->set('values.fiscal_year_start_month', 7)
        ->call('save')
        ->assertHasNoErrors();

    expect(Settings::get('default_currency'))->toBe('USD')
        // Stored as the kind of value it is, not as the string a browser
        // sends: a month that comes back as "7" would compare wrong
        // everywhere it is read as a number.
        ->and(Settings::get('fiscal_year_start_month'))->toBe(7)
        ->and(Settings::get('warn_threshold_percent'))->toBe(65);

    // And the readers read it: the currency and the digits are Format's,
    // and the fiscal year is the one a period is measured against.
    expect(Format::money(1200))->toContain(__('common.currency.USD'))
        ->and(Format::usesArabicNumerals())->toBeTrue()
        ->and(DateRange::preset(DatePreset::ThisYear)->start->month)->toBe(7);
});

test('no ceiling at all is stored as nothing, not as zero', function () {
    Settings::set('global_monthly_max', '50000.00');

    Livewire::test(Panel::class)
        ->assertSet('values.global_monthly_max', '50000.00')
        ->set('values.global_monthly_max', '')
        ->call('save')
        ->assertHasNoErrors();

    expect(Settings::get('global_monthly_max'))->toBeNull();
});

test('a value the system cannot hold is refused', function () {
    $component = Livewire::test(Panel::class);

    $component->set('values.default_locale', 'fr')
        ->call('save')
        ->assertHasErrors(['values.default_locale']);

    $component->set('values.default_locale', 'ar')
        ->set('values.warn_threshold_percent', 140)
        ->call('save')
        ->assertHasErrors(['values.warn_threshold_percent']);

    $component->set('values.warn_threshold_percent', 80)
        ->set('values.company_name', '')
        ->call('save')
        ->assertHasErrors(['values.company_name']);

    // And nothing was written on the way past.
    expect(Settings::get('default_locale'))->toBe(Settings::DEFAULTS['default_locale'])
        ->and(Settings::get('warn_threshold_percent'))->toBe(80);
});

test('a setting can be put back to its default, and the row goes with it', function () {
    Settings::set('warn_threshold_percent', 40);

    expect(Settings::get('warn_threshold_percent'))->toBe(40);

    Livewire::test(Panel::class)
        ->call('restore', 'warn_threshold_percent')
        ->assertSet('values.warn_threshold_percent', Settings::DEFAULTS['warn_threshold_percent']);

    // Forgotten rather than overwritten, so the setting goes on being
    // whatever the system decides rather than being frozen at today's
    // answer.
    expect(Settings::all())->not->toHaveKey('warn_threshold_percent')
        ->and(Settings::get('warn_threshold_percent'))
        ->toBe(Settings::DEFAULTS['warn_threshold_percent']);
});

test('only a setting that was actually moved is offered a way back', function () {
    // Nothing stored at all: every setting is already on its default, so
    // there is nothing to put back.
    DB::table('settings')->delete();
    Settings::flush();

    Livewire::test(Panel::class)->assertDontSee(__('common.actions.reset'));

    Settings::set('warn_threshold_percent', 40);

    Livewire::test(Panel::class)->assertSee(__('common.actions.reset'));

    // And a row holding exactly the default is not a change either.
    Settings::set('warn_threshold_percent', Settings::DEFAULTS['warn_threshold_percent']);

    Livewire::test(Panel::class)->assertDontSee(__('common.actions.reset'));
});

test('a key nobody wrote a setting for is not a setting', function () {
    Livewire::test(Panel::class)->call('restore', 'nonsense');

    expect(Settings::all())->not->toHaveKey('nonsense');
});

test('the company names itself, and the system says so wherever it says a name', function () {
    Livewire::test(Panel::class)
        ->set('values.company_name', 'إكستريم للمقاولات')
        ->call('save')
        ->assertHasNoErrors();

    expect(CompanyMark::name())->toBe('إكستريم للمقاولات');

    $this->get(route('dashboard'))->assertOk()->assertSee('إكستريم للمقاولات');

    // And with nothing stored it is the name in the translations, so a
    // fresh installation reads as finished rather than as blank.
    Settings::forget('company_name');

    expect(CompanyMark::name())->toBe(__('common.company'));
});

test('a logo is kept the moment it is picked, and is served from the private disk', function () {
    Storage::fake(CompanyMark::DISK);

    expect(CompanyMark::hasLogo())->toBeFalse()
        // The square the system draws itself, until there is one to draw
        // instead.
        ->and(CompanyMark::source())->toBe(BrandMark::source());

    Livewire::test(Panel::class)
        ->set('logo', UploadedFile::fake()->image('logo.png', 128, 128))
        ->assertHasNoErrors();

    $path = CompanyMark::path();

    expect($path)->not->toBeNull()
        ->and(Storage::disk(CompanyMark::DISK)->exists($path))->toBeTrue()
        ->and(CompanyMark::source())->toStartWith('data:image/png;base64,');

    // Behind the login, and nowhere under public/.
    $this->get(route('settings.logo'))->assertOk();

    expect(CompanyMark::url())->toStartWith(route('settings.logo'));

    $this->get(route('dashboard'))->assertOk()->assertSee(route('settings.logo'), false);
});

test('removing the logo takes the file with it', function () {
    Storage::fake(CompanyMark::DISK);

    $component = Livewire::test(Panel::class)
        ->set('logo', UploadedFile::fake()->image('logo.png'));

    $path = CompanyMark::path();

    $component->call('removeLogo');

    expect(CompanyMark::hasLogo())->toBeFalse()
        ->and(Storage::disk(CompanyMark::DISK)->exists($path))->toBeFalse()
        ->and(CompanyMark::source())->toBe(BrandMark::source());

    // And the route has nothing to serve rather than an error.
    $this->get(route('settings.logo'))->assertNotFound();
});

test('a logo that is not a picture is refused, and nothing is kept', function () {
    Storage::fake(CompanyMark::DISK);

    Livewire::test(Panel::class)
        ->set('logo', UploadedFile::fake()->create('books.pdf', 20, 'application/pdf'))
        ->assertHasErrors(['logo']);

    expect(CompanyMark::hasLogo())->toBeFalse();
});

test('a setting pointing at a file that is gone is no logo at all', function () {
    Storage::fake(CompanyMark::DISK);

    Settings::set('company_logo', 'company/vanished.png');

    expect(CompanyMark::path())->toBeNull()
        ->and(CompanyMark::url())->toBeNull()
        ->and(CompanyMark::source())->toBe(BrandMark::source());

    $this->get(route('settings.logo'))->assertNotFound();
});

test('the screen is behind the login', function () {
    auth()->logout();

    $this->get(route('settings.index'))->assertRedirect(route('login'));
    $this->get(route('settings.logo'))->assertRedirect(route('login'));
});
