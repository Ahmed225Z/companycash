<?php

use App\Support\Format;
use App\Support\Icon;
use App\Support\Settings;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/*
| P4.4 — the component library. These tests hold the behaviour that is easy
| to break and invisible in a screenshot: what the markup promises to
| assistive technology, how a control finds its own validation error, and
| which way a sort link will flip next.
*/

test('a button is a button, and a link when it is given somewhere to go', function () {
    $this->blade('<x-ui.button>Save</x-ui.button>')
        ->assertSee('<button', false)
        ->assertSee('type="button"', false)
        ->assertSee('Save');

    $this->blade('<x-ui.button href="/expenses">Go</x-ui.button>')
        ->assertSee('<a href="/expenses"', false);
});

test('a loading button stops being pressable and says why', function () {
    $rendered = $this->blade('<x-ui.button :loading="true">Saving</x-ui.button>');

    $rendered->assertSee('aria-busy="true"', false)
        ->assertSee('disabled', false)
        // The spinner replaces the leading icon rather than joining it.
        ->assertSee('animate-spin', false);
});

test('a link cannot be disabled, so it is marked and made inert instead', function () {
    $this->blade('<x-ui.button href="/x" :disabled="true">Nope</x-ui.button>')
        ->assertSee('aria-disabled="true"', false)
        ->assertSee('pointer-events-none', false)
        ->assertDontSee('<a href="/x" class', false);
});

test('each button intent paints from its own tokens', function (string $variant, string $marker) {
    $this->blade('<x-ui.button variant="'.$variant.'">x</x-ui.button>')->assertSee($marker, false);
})->with([
    ['primary', 'bg-brand-gradient'],
    ['secondary', 'border-line-strong'],
    ['ghost', 'hover:bg-surface-sunken'],
    ['danger', 'bg-danger'],
]);

test('a badge pairs a soft fill with ink that can be read on it', function () {
    $this->blade('<x-ui.badge variant="danger">over</x-ui.badge>')
        ->assertSee('bg-danger-soft', false)
        ->assertSee('text-danger-ink', false);
});

test('a field ties its label, its hint and its control together', function () {
    $rendered = $this->blade('<x-ui.input label="Name" name="title" hint="Shown in tables" />');

    $rendered->assertSee('for="title"', false)
        ->assertSee('id="title"', false)
        ->assertSee('aria-describedby="title-hint"', false)
        ->assertSee('id="title-hint"', false);
});

test('a control finds its own error in the validation bag', function () {
    $errors = new ViewErrorBag;
    $errors->put('default', new MessageBag(['title' => 'الاسم مطلوب.']));
    View::share('errors', $errors);

    $this->blade('<x-ui.input label="Name" name="title" hint="Shown in tables" />')
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('aria-describedby="title-error"', false)
        ->assertSee('الاسم مطلوب.', false)
        // Once something is wrong, the hint steps out of the way.
        ->assertDontSee('Shown in tables');
});

test('a select marks the chosen option and can offer a placeholder', function () {
    $this->blade('<x-ui.select name="type" placeholder="Pick one" :options="[\'a\' => \'Fixed\', \'b\' => \'Variable\']" selected="b" />')
        ->assertSee('<option value="b" selected>Variable</option>', false)
        ->assertSee('Pick one');
});

test('a toggle keeps a real checkbox behind it', function () {
    $this->blade('<x-ui.toggle name="active" label="Active" :checked="true" />')
        ->assertSee('type="checkbox"', false)
        ->assertSee('checked', false)
        ->assertSee('class="peer sr-only"', false);
});

test('money is an LTR island carrying its currency', function () {
    // The chip names the currency the way the page's language names it
    // (P5.3), not by its ISO code.
    $this->blade('<x-ui.money-input name="amount" />')
        ->assertSee('dir="ltr"', false)
        ->assertSee('inputmode="decimal"', false)
        ->assertSee('data-numeric', false)
        ->assertSee(Format::currencySymbol(Settings::get('default_currency')));
});

test('a date range shares one label and labels each end for a screen reader', function () {
    $this->blade('<x-ui.date-range label="Period" from="start" to="end" />')
        ->assertSee('aria-label="'.__('common.date_from').'"', false)
        ->assertSee('aria-label="'.__('common.date_to').'"', false);
});

test('a sortable column says which way it is sorted and which way it will go', function () {
    $rendered = $this->blade(
        '<x-ui.table sort="amount" direction="asc">
            <x-slot:head><x-ui.table.column field="amount">Amount</x-ui.table.column></x-slot:head>
        </x-ui.table>'
    );

    $rendered->assertSee('aria-sort="ascending"', false)
        // Already ascending, so the link offers the other direction.
        ->assertSee('direction=desc', false);
});

test('a column that is not the sorted one reports no sort at all', function () {
    $this->blade(
        '<x-ui.table sort="amount" direction="asc">
            <x-slot:head><x-ui.table.column field="date">Date</x-ui.table.column></x-slot:head>
        </x-ui.table>'
    )->assertSee('aria-sort="none"', false);
});

test('a numeric cell is aligned and set in tabular figures', function () {
    $this->blade('<x-ui.table.cell :numeric="true">45,000.00</x-ui.table.cell>')
        ->assertSee('data-numeric', false)
        ->assertSee('text-end', false);
});

test('pagination counts out loud and marks the page you are on', function () {
    $paginator = new LengthAwarePaginator(range(1, 15), 128, 15, 3, ['path' => '/expenses']);

    $this->blade('<x-ui.pagination :paginator="$paginator" />', ['paginator' => $paginator])
        ->assertSee(__('common.pagination_summary', ['first' => 31, 'last' => 45, 'total' => 128]))
        ->assertSee('aria-current="page"', false)
        ->assertSee('aria-label="'.__('common.previous').'"', false);
});

test('pagination says nothing when everything fits on one page', function () {
    $paginator = new LengthAwarePaginator(range(1, 4), 4, 15, 1, ['path' => '/expenses']);

    expect(trim($this->blade('<x-ui.pagination :paginator="$paginator" />', ['paginator' => $paginator])->__toString()))
        ->toBe('');
});

test('an avatar falls back to initials, and takes them safely from an Arabic name', function () {
    $this->blade('<x-ui.avatar name="أحمد أشرف" />')->assertSee('أأ', false);

    $this->blade('<x-ui.avatar name="Xtreme Admin" />')->assertSee('XA', false);

    $this->blade('<x-ui.avatar name="Ahmed" src="/me.jpg" />')
        ->assertSee('<img src="/me.jpg"', false)
        ->assertSee('alt="Ahmed"', false);
});

test('the last crumb is where you are, so it is not a link', function () {
    $rendered = $this->blade(
        '<x-ui.breadcrumbs :items="[[\'label\' => \'Home\', \'url\' => \'/\'], [\'label\' => \'Rent\']]" />'
    );

    $rendered->assertSee('aria-current="page"', false)
        ->assertSee('<a href="/"', false)
        ->assertDontSee('<a href="">', false);
});

test('an icon is inlined from the file, and a decorative one is hidden', function () {
    $this->blade('<x-ui.icon name="check" />')
        ->assertSee('aria-hidden="true"', false)
        // The path out of lucide's own file, not a copy typed here.
        ->assertSee(Icon::body('check'), false);

    $this->blade('<x-ui.icon name="check" label="Done" />')
        ->assertSee('role="img"', false)
        ->assertSee('aria-label="Done"', false);
});

test('an icon that is not in the set fails loudly rather than rendering nothing', function () {
    expect(fn () => Icon::body('definitely-not-an-icon'))->toThrow(InvalidArgumentException::class)
        ->and(Icon::exists('definitely-not-an-icon'))->toBeFalse()
        ->and(Icon::exists('check'))->toBeTrue();

    // A name that could reach outside the folder never gets that far.
    expect(fn () => Icon::body('../../../.env'))->toThrow(InvalidArgumentException::class);
});

test('every icon the interface references is actually on disk', function () {
    expect(Icon::available())->not->toBeEmpty();

    foreach (Icon::available() as $name) {
        expect(Icon::body($name))->not->toBeEmpty();
    }
});

test('a stat card draws the series itself and keeps the figure tabular', function () {
    $rendered = $this->blade('<x-ui.stat-card label="Total" value="100" :series="[1, 5, 3]" />');

    $rendered->assertSee('<polyline points="0,30 50,2 100,16"', false)
        ->assertSee('data-numeric', false);
});

test('whether a rise is good news is the page\'s call, not the card\'s', function () {
    // Plain: up is good.
    $this->blade('<x-ui.stat-card label="x" value="1" :change="12.0" />')
        ->assertSee('text-success-ink', false);

    // Inverted: spending more is a rise and a problem at once.
    $this->blade('<x-ui.stat-card label="x" value="1" :change="12.0" :invert="true" />')
        ->assertSee('text-danger-ink', false);

    // Standing still is neither.
    $this->blade('<x-ui.stat-card label="x" value="1" :change="0" />')
        ->assertSee('text-ink-subtle', false)
        ->assertDontSee('arrow-up-right');
});

test('a card shortens its headline and keeps the full figure in reach', function () {
    // P5.3: the page hands over the raw figure and the card writes it, so
    // a headline stays readable without the amount becoming unknowable.
    app()->setLocale('en');

    $this->blade('<x-ui.stat-card label="x" value="482310.25" :money="true" />')
        ->assertSee('EGP 482.3K')
        ->assertSee('title="EGP 482,310.25"', false);

    // Short enough to read whole: nothing is shortened, nothing to hover.
    $this->blade('<x-ui.stat-card label="x" value="312" />')
        ->assertSee('>312<', false)
        ->assertDontSee('title="', false);
});

test('the gallery renders every component in one request', function () {
    $this->get(route('ui-kit'))
        ->assertOk()
        ->assertSee(__('ui_kit.title'), false)
        ->assertSee('data-flip-direction', false)
        ->assertSee('data-theme-choice', false);
});
