<?php

use App\Domain\Expenses\Enums\LimitStatus;
use App\Support\Settings;
use Illuminate\Support\Facades\File;

/*
| P4.5 — the interactive components. What is worth holding here is the part
| a screenshot cannot show: that a bar's colour comes from the domain's
| verdict rather than a second opinion, that every overlay is a real
| <dialog> (which is where the focus trap and Escape come from), and that
| the chart wrapper is still listening for a theme change.
*/

test('a bar past the limit is red, at the limit is not', function (float $value, string $tone) {
    $this->blade('<x-ui.progress :value="'.$value.'" :max="10000" label="Rent" />')
        ->assertSee('data-progress-tone="'.$tone.'"', false);
})->with([
    // Under the warning threshold.
    [4200.0, 'success'],
    // At and above it — the system's own warn_threshold_percent.
    [8000.0, 'warning'],
    [9900.0, 'warning'],
    // Exactly at the limit is not over it, which is how LimitChecker reads
    // it too: isOver is a strict comparison.
    [10000.0, 'warning'],
    [10000.01, 'danger'],
    [17500.0, 'danger'],
]);

test('the warning threshold comes from settings, so moving it moves every bar', function () {
    Settings::set('warn_threshold_percent', 50);

    $this->blade('<x-ui.progress :value="6000" :max="10000" label="Rent" />')
        ->assertSee('data-progress-tone="warning"', false);

    Settings::forget('warn_threshold_percent');

    $this->blade('<x-ui.progress :value="6000" :max="10000" label="Rent" />')
        ->assertSee('data-progress-tone="success"', false);
});

test('a status handed in wins, including the state a percentage cannot say', function () {
    // Barely spent, but under its minimum: information, not a warning, and
    // no percentage could work that out.
    $this->blade('<x-ui.progress :value="1200" :max="20000" status="under_min" />')
        ->assertSee('data-progress-tone="info"', false)
        ->assertSee('bg-info', false);

    foreach (LimitStatus::cases() as $status) {
        $this->blade('<x-ui.progress :value="1" :max="10" status="'.$status->value.'" />')
            ->assertSee('data-progress-tone="'.$status->tone().'"', false);
    }
});

test('the bar stops at full while the figure keeps counting', function () {
    $rendered = $this->blade('<x-ui.progress :value="17500" :max="10000" label="Travel" />');

    $rendered->assertSee('--bar-value: 100%', false)
        ->assertSee('aria-valuenow="17500"', false)
        ->assertSee('aria-valuemax="10000"', false)
        ->assertSee('175%');
});

test('every overlay is a real dialog, which is where the focus trap comes from', function () {
    $this->blade('<x-ui.modal name="edit" title="Edit" />')
        ->assertSee('<dialog id="dialog-edit"', false)
        ->assertSee('aria-labelledby="dialog-edit-title"', false)
        ->assertSee('data-dialog-close', false);

    $this->blade('<x-ui.drawer name="details" title="Details" />')
        ->assertSee('<dialog id="dialog-details"', false)
        ->assertSee('aria-labelledby="dialog-details-title"', false);

    $this->blade('<x-ui.command-palette :commands="[]" />')
        ->assertSee('<dialog id="dialog-command-palette"', false);
});

test('an overlay keeps itself open through a Livewire re-render', function () {
    /*
    | showModal() writes the `open` attribute; the server never does. So a
    | morph of a component with an open dialog in it sees an attribute its
    | new HTML does not have and takes it away — the drawer shuts itself
    | the moment anything inside it talks to the server. wire:ignore.self
    | leaves the element's own attributes alone and morphs its contents as
    | usual, which is the whole of the fix.
    */
    $this->blade('<x-ui.modal name="edit" title="Edit" />')->assertSee('wire:ignore.self', false);
    $this->blade('<x-ui.drawer name="details" title="Details" />')->assertSee('wire:ignore.self', false);
});

test('a drawer takes its side logically, so it follows the direction of the page', function () {
    $this->blade('<x-ui.drawer name="a" title="A" side="end" />')->assertSee('ms-auto', false);
    $this->blade('<x-ui.drawer name="b" title="B" side="start" />')->assertSee('me-auto', false);
});

test('a dropdown is a popover with a trigger that reports its state', function () {
    $rendered = $this->blade('<x-ui.dropdown label="Actions"><x-ui.dropdown-item>Edit</x-ui.dropdown-item></x-ui.dropdown>');

    $html = $rendered->__toString();

    expect($html)->toContain('popover')
        ->toContain('aria-haspopup="true"')
        ->toContain('aria-expanded="false"')
        ->toContain('role="menu"')
        ->toContain('role="menuitem"');

    // The trigger and the menu have to agree on the id, or nothing opens.
    preg_match('/popovertarget="([^"]+)"/', $html, $target);
    preg_match('/<div id="([^"]+)"\s+popover/', $html, $menu);

    expect($target[1])->toBe($menu[1]);
});

test('tabs and their panels are wired to each other both ways', function () {
    $rendered = $this->blade(
        '<x-ui.tabs name="period" :tabs="[\'month\' => \'Month\', \'year\' => \'Year\']" active="month">
            <x-ui.tabs.panel panel="month">M</x-ui.tabs.panel>
            <x-ui.tabs.panel panel="year">Y</x-ui.tabs.panel>
        </x-ui.tabs>'
    );

    $rendered->assertSee('role="tablist"', false)
        ->assertSee('id="tab-period-month"', false)
        ->assertSee('aria-controls="tabpanel-period-month"', false)
        ->assertSee('id="tabpanel-period-month"', false)
        ->assertSee('aria-labelledby="tab-period-month"', false)
        // The live tab is the only one in the tab order.
        ->assertSee('aria-selected="true"', false)
        ->assertSee('tabindex="-1"', false);

    // Only the inactive panel is hidden.
    expect(substr_count($rendered->__toString(), 'hidden'))->toBe(1);
});

test('the toast region is polite, and every variant has markup waiting', function () {
    $rendered = $this->blade('<x-ui.toast />');

    $rendered->assertSee('aria-live="polite"', false);

    foreach (['info', 'success', 'warning', 'danger'] as $variant) {
        $rendered->assertSee('data-toast-template="'.$variant.'"', false);
    }
});

test('a toast flashed from the server is in the page before any script runs', function () {
    session()->put('toasts', [['variant' => 'success', 'message' => 'اتحفظ المصروف.']]);

    $this->blade('<x-ui.toast />')
        ->assertSee('اتحفظ المصروف.', false)
        ->assertSee('data-variant="success"', false);
});

test('a banner interrupts only when it is a warning', function () {
    $this->blade('<x-ui.alert-banner variant="danger">over</x-ui.alert-banner>')
        ->assertSee('role="alert"', false);

    $this->blade('<x-ui.alert-banner variant="warning">near</x-ui.alert-banner>')
        ->assertSee('role="alert"', false);

    $this->blade('<x-ui.alert-banner variant="info">fyi</x-ui.alert-banner>')
        ->assertSee('role="status"', false);
});

test('a tooltip is tied to what it describes', function () {
    $html = $this->blade('<x-ui.tooltip text="Counts children too"><span>?</span></x-ui.tooltip>')->__toString();

    preg_match('/aria-describedby="([^"]+)"/', $html, $described);
    preg_match('/id="(tooltip-[^"]+)"/', $html, $bubble);

    expect($described[1])->toBe($bubble[1])
        ->and($html)->toContain('role="tooltip"');
});

test('a skeleton is shown, never announced, and holds still when asked to', function () {
    $this->blade('<x-ui.skeleton variant="text" :lines="2" />')
        ->assertSee('aria-hidden="true"', false)
        ->assertSee('motion-safe:animate-pulse', false);
});

test('a branch of the tree opens natively; a leaf keeps the same indent', function () {
    $branch = $this->blade('<x-ui.tree-item label="Fixed" :depth="0" :branch="true" :open="true" />');

    expect($branch->__toString())
        ->toMatch('/<details\s+open[\s>]/')
        ->toContain('<summary');

    $leaf = $this->blade('<x-ui.tree-item label="Office rent" :depth="2" href="/x" />');

    $leaf->assertDontSee('<details', false)
        // 0.5rem + two levels of 1.25rem.
        ->assertSee('padding-inline-start: 3rem', false);
});

test('an empty state offers the way out, not just the bad news', function () {
    $this->blade(
        '<x-ui.empty-state title="Nothing here" description="Try another period."><x-slot:actions>Add</x-slot:actions></x-ui.empty-state>'
    )->assertSee('Nothing here')->assertSee('Try another period.')->assertSee('Add');
});

test('a chart hands over its data and nothing about ApexCharts', function () {
    $rendered = $this->blade(
        '<x-ui.chart type="bar" :height="300" :currency="true" :series="[[\'name\' => \'Spend\', \'data\' => [1, 2]]]" :categories="[\'Jan\', \'Feb\']" />'
    );

    $html = $rendered->__toString();

    expect($html)->toContain('data-chart=')
        ->toContain('min-height: 300px');

    preg_match("/data-chart='([^']+)'/", $html, $matches);

    $config = json_decode(html_entity_decode($matches[1], ENT_QUOTES), true);

    expect($config['type'])->toBe('bar')
        ->and($config['height'])->toBe(300)
        ->and($config['categories'])->toBe(['Jan', 'Feb'])
        ->and($config['series'][0]['name'])->toBe('Spend')
        // `true` is resolved into the actual currency before it leaves PHP.
        ->and($config['currency'])->toBe(Settings::get('default_currency'));
});

test('the chart wrapper is still listening for the things it cannot inherit', function () {
    $module = File::get(resource_path('js/ui/charts.js'));

    expect($module)
        // Repaints with the theme, which is the whole point of the wrapper.
        ->toContain("document.addEventListener('theme:changed', repaint)")
        ->toContain("document.addEventListener('direction:changed', repaint)")
        // Colours are read from the tokens, never written here.
        ->toContain("token('--color-brand-500')")
        ->toContain('opposite: isRtl()')
        // And the heaviest dependency in the build only loads with a chart.
        ->toContain("await import('apexcharts')");
});

test('commands can be found by a word that is not in their label', function () {
    $this->blade(
        '<x-ui.command-palette :commands="[[\'label\' => \'المصروفات\', \'url\' => \'/expenses\', \'keywords\' => \'Expenses Spending\']]" />'
    )->assertSee('data-haystack="المصروفات expenses spending"', false);
});

test('the gallery still renders every component in one request', function () {
    $this->get(route('ui-kit'))
        ->assertOk()
        ->assertSee('<dialog id="dialog-kit-modal"', false)
        ->assertSee('<dialog id="dialog-kit-drawer-end"', false)
        ->assertSee('<dialog id="dialog-command-palette"', false)
        ->assertSee('data-chart=', false)
        ->assertSee('role="tablist"', false)
        ->assertSee('data-toast-region', false);
});
