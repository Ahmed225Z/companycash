<?php

use App\Support\Format;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/*
| P5.3 — how a figure and a date are written down.
|
| A unit test in spirit: Format has no collaborators beyond the language
| files and the settings table, but it reads both, so it is exercised with
| the application booted rather than in isolation.
|
| The values pinned here are the ones a money bug hides behind — zero, a
| figure with a half piastre, a figure wide enough to group twice, and a
| negative — in both languages, because a formatter that is right in one
| of them is the usual way this breaks.
*/

test('an amount is written the way its language writes money', function () {
    app()->setLocale('ar');

    expect(Format::money(0))->toBe('0.00 ج.م')
        ->and(Format::money(1234.5))->toBe('1,234.50 ج.م')
        ->and(Format::money(1000000))->toBe('1,000,000.00 ج.م')
        ->and(Format::money(-250.5))->toBe('-250.50 ج.م');

    app()->setLocale('en');

    expect(Format::money(0))->toBe('EGP 0.00')
        ->and(Format::money(1234.5))->toBe('EGP 1,234.50')
        ->and(Format::money(1000000))->toBe('EGP 1,000,000.00')
        ->and(Format::money(-250.5))->toBe('EGP -250.50');
});

test('an amount that arrives as an exact string stays exact', function () {
    // Money hands figures around as strings; nothing is lost on the way
    // to the screen.
    app()->setLocale('ar');

    expect(Format::money('1234.50'))->toBe('1,234.50 ج.م')
        ->and(Format::money('0.00'))->toBe('0.00 ج.م')
        ->and(Format::money(null))->toBe('0.00 ج.م');
});

test('the global helper is the same formatter', function () {
    app()->setLocale('en');

    expect(money(12500))->toBe(Format::money(12500))
        ->and(money(12500))->toBe('EGP 12,500.00');
});

test('the currency follows the setting, and an unknown one keeps its code', function () {
    Settings::set('default_currency', 'USD');

    app()->setLocale('ar');
    expect(Format::money(100))->toBe('100.00 دولار');

    app()->setLocale('en');
    expect(Format::money(100))->toBe('USD 100.00');

    Settings::set('default_currency', 'XYZ');
    expect(Format::money(100))->toBe('XYZ 100.00');
});

test('a caller can name the currency for one figure', function () {
    app()->setLocale('en');

    expect(Format::money(100, 'EUR'))->toBe('EUR 100.00')
        ->and(Format::currencySymbol('EGP'))->toBe('EGP');
});

test('latin digits are the default', function () {
    expect(Settings::get('numerals'))->toBe(Format::LATIN)
        ->and(Format::usesArabicNumerals())->toBeFalse();

    app()->setLocale('ar');

    expect(Format::money(12500))->toBe('12,500.00 ج.م');
});

test('the arabic numerals setting changes the digits and nothing else', function () {
    Settings::set('numerals', Format::ARABIC);
    app()->setLocale('ar');

    expect(Format::usesArabicNumerals())->toBeTrue()
        // The grouping and the decimal point stay where a reader of
        // figures expects them; only the glyphs move.
        ->and(Format::money(12500))->toBe('١٢,٥٠٠.٠٠ ج.م')
        ->and(Format::number(1234.5, 2))->toBe('١,٢٣٤.٥٠')
        ->and(Format::date('2026-10-21'))->toBe('٢١ أكتوبر ٢٠٢٦');
});

test('arabic digits do not follow the reader into English', function () {
    Settings::set('numerals', Format::ARABIC);
    app()->setLocale('en');

    expect(Format::usesArabicNumerals())->toBeFalse()
        ->and(Format::money(12500))->toBe('EGP 12,500.00');
});

test('a large figure is shortened, and a small one is left alone', function () {
    app()->setLocale('en');

    expect(Format::compact(12500))->toBe('12.5K')
        ->and(Format::compact(1200000))->toBe('1.2M')
        // One whole million is 1M, not 1.0M.
        ->and(Format::compact(1000000))->toBe('1M')
        ->and(Format::compact(2500000000))->toBe('2.5B')
        ->and(Format::compact(-1200000))->toBe('-1.2M')
        // Under the threshold the figure is short enough to read whole.
        ->and(Format::compact(9999))->toBe('9,999')
        ->and(Format::compact(312))->toBe('312');

    app()->setLocale('ar');

    expect(Format::compact(12500))->toBe('12.5 ألف')
        ->and(Format::compact(1200000))->toBe('1.2 مليون')
        ->and(Format::compact(2500000000))->toBe('2.5 مليار');
});

test('a shortened amount keeps its currency, and a small one its piastres', function () {
    app()->setLocale('ar');

    expect(Format::moneyCompact(482310.25))->toBe('482.3 ألف ج.م')
        ->and(Format::moneyCompact(250.5))->toBe('250.50 ج.م');

    app()->setLocale('en');

    expect(Format::moneyCompact(482310.25))->toBe('EGP 482.3K');
});

test('a percentage is a figure with a sign on it', function () {
    expect(Format::percent(12.4))->toBe('12.4%')
        ->and(Format::percent(100, 0))->toBe('100%')
        ->and(Format::percent(0))->toBe('0.0%');
});

test('a date is written in the language being read', function () {
    app()->setLocale('ar');

    expect(Format::date('2026-10-21'))->toBe('21 أكتوبر 2026')
        ->and(Format::date('2026-10-21', 'short'))->toBe('21/10/2026')
        ->and(Format::date('2026-10-21', 'long'))->toBe('21 أكتوبر 2026')
        ->and(Format::monthYear('2026-10-21'))->toBe('أكتوبر 2026')
        ->and(Format::dateTime('2026-10-21 11:02'))->toBe('21 أكتوبر 2026 · 11:02');

    app()->setLocale('en');

    expect(Format::date('2026-10-21'))->toBe('21 Oct 2026')
        ->and(Format::date('2026-10-21', 'long'))->toBe('21 October 2026')
        ->and(Format::monthYear('2026-10-21'))->toBe('October 2026');
});

test('a date with nothing in it formats to nothing', function () {
    expect(Format::date(null))->toBe('')
        ->and(Format::date(''))->toBe('')
        ->and(Format::dateTime(null))->toBe('')
        ->and(Format::monthYear(null))->toBe('');
});

test('a Carbon date is formatted on the day it holds', function () {
    // The accessor on Expense hands dates over as Carbon at the start of
    // the day; the formatter must not shift one across midnight.
    app()->setLocale('en');

    expect(Format::date(Carbon::parse('2026-10-21')->startOfDay()))
        ->toBe('21 Oct 2026')
        ->and(Format::date(Carbon::parse('2026-12-31 23:30')))
        ->toBe('31 Dec 2026');
});

test('the hijri date stays off until it is asked for', function () {
    expect(Settings::get('show_hijri'))->toBeFalse();

    app()->setLocale('ar');

    expect(Format::date('2026-10-21'))->toBe('21 أكتوبر 2026');
});

test('the hijri date is shown beside the gregorian one, never instead', function () {
    Settings::set('show_hijri', true);

    app()->setLocale('ar');

    expect(Format::date('2026-10-21'))
        ->toStartWith('21 أكتوبر 2026 (')
        ->toEndWith(')')
        ->toContain('1448');

    app()->setLocale('en');

    expect(Format::date('2026-10-21'))
        ->toStartWith('21 Oct 2026 (')
        ->toContain('1448');

    // A month label and a timestamp are not doubled up: one carries no day
    // to convert, the other would bury its clock.
    expect(Format::monthYear('2026-10-21'))->toBe('October 2026')
        ->and(Format::dateTime('2026-10-21 11:02'))->toBe('21 Oct 2026 · 11:02');
});

test('no view writes a figure or a date by hand', function () {
    /*
    | The acceptance criterion for P5.3: a view asks Format for the words,
    | it does not assemble them. A currency written into a template is the
    | same bug one step earlier — it is right until the setting changes.
    */
    $banned = [
        '/\bnumber_format\s*\(/' => 'number_format()',
        '/->format\s*\(\s*[\'"]/' => 'a date formatted in place',
        '/[\'"]EGP[\'"]/' => 'a currency code written in',
        '/ج\.م/u' => 'a currency symbol written in',
    ];

    $offenders = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        $relative = Str::after($file->getPathname(), resource_path('views').DIRECTORY_SEPARATOR);

        foreach (file($file->getPathname()) as $number => $line) {
            foreach ($banned as $pattern => $what) {
                if (preg_match($pattern, $line)) {
                    $offenders[] = $relative.':'.($number + 1).' → '.$what;
                }
            }
        }
    }

    expect($offenders)->toBe([]);
});
