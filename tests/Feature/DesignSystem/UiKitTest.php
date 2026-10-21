<?php

use App\Http\Middleware\DevelopmentOnly;

/*
| P4.6 — the gallery itself.
|
| Two things are worth holding here. The page must not exist on a real
| server, which is a security property and so gets a test rather than a
| comment. And the index, the sections and the two language files have to
| stay in step: a gallery that quietly stops listing a component is worse
| than no gallery, because it is trusted.
*/

test('the gallery is not on a real server', function () {
    app()['env'] = 'production';

    $this->get('/ui-kit')->assertNotFound();
})->after(fn () => app()['env'] = 'testing');

test('a developer can still reach it', function (string $environment) {
    app()['env'] = $environment;

    $this->get('/ui-kit')->assertOk();
})->with(DevelopmentOnly::ENVIRONMENTS)->after(fn () => app()['env'] = 'testing');

test('the gallery is read in whichever language the switch has chosen', function (
    string $locale,
    string $direction,
    string $font,
) {
    // The kit goes through the product's own language switch (P5.2) rather
    // than a mechanism of its own, so what is reviewed here is the real one.
    $this->withSession(['locale' => $locale])
        ->get('/ui-kit')
        ->assertOk()
        ->assertSee('lang="'.$locale.'"', false)
        ->assertSee('dir="'.$direction.'"', false)
        ->assertSee('class="lang-'.$locale.'"', false)
        // The typeface and its preload follow the locale, not a second switch.
        ->assertSee($font.'.woff2', false)
        ->assertSee(__('ui_kit.sections.buttons', [], $locale), false);
})->with([
    ['en', 'ltr', 'plus-jakarta-sans-latin-variable'],
    ['ar', 'rtl', 'ibm-plex-sans-arabic-arabic-400'],
]);

test('all three switches are on the page', function () {
    $html = $this->get('/ui-kit')->assertOk()->getContent();

    expect($html)
        // Language: the product's switch, posting to the product's route.
        ->toContain(route('locale.update'))
        ->toContain('value="ar"')
        ->toContain('value="en"')
        // Direction, forced on top of the language to catch mirroring bugs.
        ->toContain('data-flip-direction')
        // Theme, the same control the product uses.
        ->toContain('data-theme-choice');
});

test('the index and the sections cannot drift apart', function () {
    $html = $this->get('/ui-kit')->assertOk()->getContent();

    foreach (array_keys(__('ui_kit.sections')) as $anchor) {
        expect($html)->toContain('id="'.$anchor.'"')
            ->and($html)->toContain('href="#'.$anchor.'"');
    }
});

test('both languages describe the same gallery', function () {
    $flatten = function (array $items, string $prefix = '') use (&$flatten): array {
        $keys = [];

        foreach ($items as $key => $value) {
            $keys = array_merge(
                $keys,
                is_array($value) ? $flatten($value, $prefix.$key.'.') : [$prefix.$key]
            );
        }

        sort($keys);

        return $keys;
    };

    expect($flatten(require lang_path('en/ui_kit.php')))
        ->toBe($flatten(require lang_path('ar/ui_kit.php')));
});

test('every component family is on show', function () {
    $html = $this->get('/ui-kit')->assertOk()->getContent();

    $markers = [
        'buttons' => 'bg-brand-gradient',
        'badges' => 'bg-success-soft',
        'stat cards' => '<polyline points=',
        'inputs' => 'field-control',
        'table' => 'aria-sort',
        'pagination' => 'aria-current="page"',
        'avatars' => 'rounded-pill',
        'breadcrumbs' => __('common.breadcrumbs'),
        'progress' => 'role="progressbar"',
        'banners' => 'role="alert"',
        'modal' => '<dialog id="dialog-kit-modal"',
        'drawers, both sides' => '<dialog id="dialog-kit-drawer-start"',
        'dropdown' => 'role="menu"',
        'tabs' => 'role="tablist"',
        'toast' => 'data-toast-region',
        'command palette' => 'data-command-palette',
        'tooltip' => 'role="tooltip"',
        'charts' => 'data-chart=',
        'tree' => '<summary',
        'empty state' => __('ui_kit.demo.empty_title'),
        'skeleton' => 'motion-safe:animate-pulse',
        'icons' => 'title="receipt"',
    ];

    // Collected rather than asserted one by one: the failure should name
    // everything that went missing, not just the first thing.
    $missing = array_keys(array_filter(
        $markers,
        fn (string $marker) => ! str_contains($html, $marker),
    ));

    expect($missing)->toBe([]);
});

test('the four charts cover the shapes the dashboard will need', function () {
    $html = $this->get('/ui-kit')->assertOk()->getContent();

    foreach (['area', 'bar', 'line', 'donut'] as $type) {
        // The config rides in a single-quoted attribute, so it is not escaped.
        expect($html)->toContain('"type":"'.$type.'"');
    }
});
