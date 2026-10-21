<?php

use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Support\Locale;
use App\Support\Settings;
use Illuminate\Support\Facades\File;

/*
| P5.2 — which language a request is answered in, and what follows from it.
|
| The order of the three sources is the whole of this feature, so each step
| of it is pinned here: a browser's own choice beats the system default,
| which beats the one in config, and nonsense at any level falls through
| rather than breaking the page.
|
| The second half guards the layout rule. A right-to-left interface built
| out of `ml-` and `left-` looks fine in English and falls apart in Arabic,
| and the only cheap moment to catch that is before the screen is written.
*/

test('a browser that has chosen is answered in its choice', function (string $locale) {
    $this->withSession([SetLocale::SESSION_KEY => $locale])
        ->get(route('login'))
        ->assertOk()
        ->assertSee('lang="'.$locale.'"', false);
})->with(Locale::supported());

test('with nothing chosen, the system default decides', function () {
    Settings::set('default_locale', 'en');

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('lang="en"', false)
        ->assertSee('dir="ltr"', false);
});

test('a choice outranks the system default', function () {
    Settings::set('default_locale', 'en');

    $this->withSession([SetLocale::SESSION_KEY => 'ar'])
        ->get(route('login'))
        ->assertOk()
        ->assertSee('lang="ar"', false);
});

test('config has the last word when nothing else does', function () {
    // No stored setting at all: the table is empty in this test database.
    config(['app.locale' => 'en']);

    $this->get(route('login'))->assertOk()->assertSee('lang="en"', false);

    config(['app.locale' => 'ar']);

    $this->get(route('login'))->assertOk()->assertSee('lang="ar"', false);
});

test('a language nobody has is stepped over, not obeyed', function () {
    Settings::set('default_locale', 'klingon');
    config(['app.locale' => 'ar']);

    $this->withSession([SetLocale::SESSION_KEY => 'elvish'])
        ->get(route('login'))
        ->assertOk()
        ->assertSee('lang="ar"', false);
});

test('the switch records the choice and returns to the page', function () {
    $this->from(route('login'))
        ->post(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect(route('login'))
        ->assertSessionHas(SetLocale::SESSION_KEY, 'en');

    $this->get(route('login'))->assertOk()->assertSee('lang="en"', false);
});

test('the switch refuses a language the system does not have', function () {
    $this->from(route('login'))
        ->post(route('locale.update'), ['locale' => 'klingon'])
        ->assertSessionHasErrors('locale')
        ->assertSessionMissing(SetLocale::SESSION_KEY);
});

test('choosing a language does not change it for everybody', function () {
    // The stored setting is the default a new browser starts on; one
    // person reading in English must not move it for the next person.
    Settings::set('default_locale', 'ar');

    $this->post(route('locale.update'), ['locale' => 'en'])->assertRedirect();

    expect(Settings::get('default_locale'))->toBe('ar');
});

test('the switch is reachable before anyone has signed in', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee(route('locale.update'), false);
});

test('the switch is in the topbar of a signed-in page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('locale.update'), false)
        // Marked up as a pressed state, the way the appearance switch is.
        ->assertSee('aria-pressed="true"', false);
});

test('signing out does not take the language with it', function () {
    $this->actingAs(User::factory()->create())
        ->withSession([SetLocale::SESSION_KEY => 'en'])
        ->post(route('logout'))
        ->assertRedirect(route('login'))
        ->assertSessionHas(SetLocale::SESSION_KEY, 'en');
});

test('the whole page turns, not just the words', function () {
    $this->actingAs(User::factory()->create())
        ->withSession([SetLocale::SESSION_KEY => 'ar'])
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('class="lang-ar"', false)
        ->assertSee('ibm-plex-sans-arabic-arabic-400.woff2', false)
        ->assertSee(__('common.dashboard', [], 'ar'), false);
});

test('direction is a property of the language, decided in one place', function () {
    expect(Locale::direction('ar'))->toBe('rtl')
        ->and(Locale::direction('en'))->toBe('ltr')
        ->and(Locale::isRtl('ar'))->toBeTrue()
        ->and(Locale::isSupported('klingon'))->toBeFalse()
        ->and(Locale::tag('ar_EG'))->toBe('ar-EG');
});

test('no view lays itself out with left or right', function () {
    /*
    | Tailwind's physical utilities, the ones that do not mirror. Each is
    | matched as a whole class token so that `start-0`, `end-0` and the
    | logical `ms-`/`me-`/`ps-`/`pe-` family pass untouched — as do words
    | like "right" inside a sentence or a comment.
    */
    $physical = '~(?<![\w-])(?:'
        .'-?(?:ml|mr|pl|pr)-[\w./\[\]%-]+'       // margins and padding
        .'|-?(?:left|right)-[\w./\[\]%-]+'       // inset offsets
        .'|text-(?:left|right)'                  // alignment
        .'|float-(?:left|right)'                 // floats
        .'|(?:border|rounded)-[lr](?![\w-])'     // single-side borders, corners
        .'|rounded-[tb][lr](?![\w-])'            // single corners
        .'|origin-(?:left|right)'                // transform origin
        .')(?![\w-])~';

    $offenders = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        foreach (file($file->getPathname()) as $number => $line) {
            if (preg_match($physical, $line, $match)) {
                $relative = Str::after($file->getPathname(), resource_path('views').DIRECTORY_SEPARATOR);

                $offenders[] = $relative.':'.($number + 1).' → '.$match[0];
            }
        }
    }

    expect($offenders)->toBe([]);
});

test('the stylesheet is written in logical properties too', function () {
    $physical = '/(?<![\w-])(?:margin|padding|border)?-?(?:left|right)\s*:/i';

    $offenders = array_values(array_filter(
        preg_split('/\r?\n/', File::get(resource_path('css/app.css'))),
        fn (string $line) => preg_match($physical, $line) === 1,
    ));

    expect($offenders)->toBe([]);
});
