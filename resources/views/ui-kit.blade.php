@extends('layouts.showcase')

@php
    use App\Domain\Expenses\Enums\LimitStatus;
    use App\Support\Format;
    use App\Support\Icon;
    use Illuminate\Pagination\LengthAwarePaginator;

    $section = fn (string $key) => __('ui_kit.sections.'.$key);
    $note = fn (string $key, array $replace = []) => __('ui_kit.notes.'.$key, $replace);
    $label = fn (string $key) => __('ui_kit.labels.'.$key);
    $demo = fn (string $key) => __('ui_kit.demo.'.$key);

    $paginator = new LengthAwarePaginator(range(1, 15), 128, 15, 3, [
        'path' => url('ui-kit'),
        'pageName' => 'page',
    ]);

    $firstPage = new LengthAwarePaginator(range(1, 15), 45, 15, 1, [
        'path' => url('ui-kit'),
        'pageName' => 'page',
    ]);

    // Sample values stay Arabic in both languages: they stand in for data.
    // Amounts and dates are raw, the way a record hands them over — the
    // kit is showing that the formatter writes them, not the page.
    $rows = [
        ['name' => 'إيجار المقر', 'category' => 'ثابتة', 'date' => '2026-10-02', 'amount' => '45000.00', 'state' => 'danger'],
        ['name' => 'اشتراك الإنترنت', 'category' => 'تشغيلية', 'date' => '2026-10-05', 'amount' => '1850.50', 'state' => 'success'],
        ['name' => 'صيانة السيارات', 'category' => 'متغيرة', 'date' => '2026-10-11', 'amount' => '12300.75', 'state' => 'warning'],
        ['name' => 'رواتب الفريق', 'category' => 'ثابتة', 'date' => '2026-10-28', 'amount' => '310000.00', 'state' => 'info'],
    ];

    $sampleDate = '2026-10-21';
    $sampleMoment = '2026-10-21 11:02';

    $brandRamp = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    // A stand-in photograph, drawn from the icon set so the kit does not
    // need a binary asset of its own just to show the `src` state.
    $portrait = 'data:image/svg+xml;utf8,'.rawurlencode(
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
        .'<rect width="24" height="24" fill="rebeccapurple"/>'
        .'<g fill="none" stroke="white" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" '
        .'transform="translate(3 3) scale(0.75)">'.\App\Support\Icon::body('user').'</g></svg>'
    );
@endphp

@section('content')
    {{-- Colour & surfaces ---------------------------------------------- --}}
    <section id="palette" class="scroll-mt-28 space-y-4">
        <div>
            <h2 class="text-h2">{{ $section('palette') }}</h2>
            <p class="mt-1 text-caption text-ink-subtle">{{ $note('palette') }}</p>
        </div>

        <x-ui.card>
            <div class="space-y-6">
                <div class="space-y-2">
                    <p class="text-caption font-medium text-ink-muted">{{ $label('brand') }}</p>

                    {{--
                        These swatches name their token directly instead of
                        going through a utility: a class built at runtime is
                        invisible to Tailwind's scanner, and safelisting
                        twenty-two ramp steps would put them in the real
                        stylesheet for the sake of a development page. The
                        value is still the token, which is the rule.
                    --}}
                    @foreach (['brand', 'accent'] as $ramp)
                        <div class="flex flex-wrap gap-1">
                            @foreach ($brandRamp as $step)
                                <div class="h-10 w-14 rounded-control"
                                     style="background-color: var(--color-{{ $ramp }}-{{ $step }})"
                                     title="{{ $ramp }}-{{ $step }}"></div>
                            @endforeach
                        </div>
                    @endforeach

                    <div class="h-10 w-full rounded-control bg-brand-gradient" title="gradient-brand"></div>
                </div>

                <div class="space-y-2">
                    <p class="text-caption font-medium text-ink-muted">{{ $label('semantics') }}</p>

                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach (['success', 'warning', 'danger', 'info'] as $tone)
                            <div class="space-y-1">
                                <div class="h-10 rounded-control bg-{{ $tone }}" title="{{ $tone }}"></div>
                                <div class="flex h-9 items-center justify-center rounded-control bg-{{ $tone }}-soft text-caption font-medium text-{{ $tone }}-ink">
                                    {{ $tone }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="space-y-2">
                    <p class="text-caption font-medium text-ink-muted">{{ $label('surfaces') }}</p>

                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach (['canvas', 'surface', 'surface-raised', 'surface-sunken'] as $surface)
                            <div class="flex h-14 items-center justify-center rounded-control border border-line bg-{{ $surface }} text-caption text-ink-muted">
                                {{ $surface }}
                            </div>
                        @endforeach
                    </div>

                    <div class="grid grid-cols-3 gap-2">
                        @foreach (['line' => 'border-line', 'line-strong' => 'border-line-strong'] as $token => $class)
                            <div class="flex h-10 items-center justify-center rounded-control border-2 {{ $class }} text-caption text-ink-subtle">
                                {{ $token }}
                            </div>
                        @endforeach

                        <div class="flex h-10 items-center justify-center gap-2 rounded-control bg-surface-sunken text-caption">
                            @foreach (['ink' => 'text-ink', 'muted' => 'text-ink-muted', 'subtle' => 'text-ink-subtle'] as $token => $class)
                                <span class="{{ $class }}">{{ $token }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div class="space-y-2">
                        <p class="text-caption font-medium text-ink-muted">{{ $label('radii') }}</p>

                        <div class="flex flex-wrap items-end gap-3">
                            @foreach (['control' => '12', 'card' => '20', 'modal' => '28', 'pill' => '∞'] as $radius => $value)
                                <div class="flex size-16 items-center justify-center rounded-{{ $radius }} border border-line-strong bg-surface-sunken text-caption text-ink-subtle">
                                    {{ $value }}
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="space-y-2">
                        <p class="text-caption font-medium text-ink-muted">{{ $label('shadows') }}</p>

                        <div class="flex flex-wrap items-end gap-3">
                            @foreach (['xs', 'sm', 'md', 'lg', 'glow'] as $shadow)
                                <div class="flex size-16 items-center justify-center rounded-card bg-surface text-caption text-ink-subtle shadow-{{ $shadow }}">
                                    {{ $shadow }}
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </x-ui.card>
    </section>

    {{-- Typography ------------------------------------------------------ --}}
    <section id="typography" class="scroll-mt-28 space-y-4">
        <div>
            <h2 class="text-h2">{{ $section('typography') }}</h2>
            <p class="mt-1 text-caption text-ink-subtle">{{ $note('typography') }}</p>
        </div>

        <x-ui.card>
            <div class="space-y-3">
                <p class="text-display">{{ __('common.app_name') }}</p>
                <p class="text-h1">{{ $demo('specimen') }}</p>
                <p class="text-h2">{{ $demo('specimen') }}</p>
                <p class="text-h3">{{ $demo('specimen') }}</p>
                <p class="text-h4">{{ $demo('specimen') }}</p>
                <p class="text-body text-ink-muted">{{ $demo('specimen') }}</p>
                <p class="text-caption text-ink-subtle">{{ $demo('specimen') }}</p>

                <table class="mt-4 text-body">
                    <tbody>
                        @foreach ([111111, 909909.99, 1234.56] as $specimen)
                            <tr><td class="py-0.5">{{ Format::number($specimen, 2) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    </section>

    {{-- Numbers & dates -------------------------------------------------- --}}
    <section id="formatting" class="scroll-mt-28 space-y-4">
        <div>
            <h2 class="text-h2">{{ $section('formatting') }}</h2>
            <p class="mt-1 text-caption text-ink-subtle">{{ $note('formatting') }}</p>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card>
                <dl class="grid grid-cols-[1fr_auto] gap-x-6 gap-y-2.5 text-body">
                    @foreach ([
                        'money' => money(12500),
                        'money_zero' => money(0),
                        'money_negative' => money(-250.5),
                        'money_large' => Format::moneyCompact(482310.25),
                        'count_large' => Format::compact(1200000),
                    ] as $key => $sample)
                        <dt class="text-ink-muted">{{ $label($key) }}</dt>
                        <dd class="text-end text-ink" data-numeric>{{ $sample }}</dd>
                    @endforeach
                </dl>
            </x-ui.card>

            <x-ui.card>
                <dl class="grid grid-cols-[1fr_auto] gap-x-6 gap-y-2.5 text-body">
                    @foreach ([
                        'date_short' => Format::date($sampleDate, 'short'),
                        'date_medium' => Format::date($sampleDate),
                        'date_long' => Format::date($sampleDate, 'long'),
                        'date_month' => Format::monthYear($sampleDate),
                        'date_time' => Format::dateTime($sampleMoment),
                    ] as $key => $sample)
                        <dt class="text-ink-muted">{{ $label($key) }}</dt>
                        <dd class="text-end text-ink" data-numeric>{{ $sample }}</dd>
                    @endforeach
                </dl>
            </x-ui.card>

            {{-- The two settings the shapes above answer to. --}}
            <x-ui.card class="lg:col-span-2">
                <dl class="grid gap-x-6 gap-y-2.5 text-body sm:grid-cols-2">
                    <div class="flex items-baseline justify-between gap-6">
                        <dt class="text-ink-muted">{{ __('settings.fields.numerals') }}</dt>
                        <dd class="text-ink">
                            {{ __('settings.options.numerals_'.(Format::usesArabicNumerals() ? 'arabic' : 'latin')) }}
                        </dd>
                    </div>

                    <div class="flex items-baseline justify-between gap-6">
                        <dt class="text-ink-muted">{{ __('settings.fields.show_hijri') }}</dt>
                        <dd class="text-ink">
                            {{ __('common.labels.'.(Format::showsHijri() ? 'yes' : 'no')) }}
                        </dd>
                    </div>
                </dl>
            </x-ui.card>
        </div>
    </section>

    {{-- Buttons --------------------------------------------------------- --}}
    <section id="buttons" class="scroll-mt-28 space-y-4">
        <div>
            <h2 class="text-h2">{{ $section('buttons') }}</h2>
            <p class="mt-1 text-caption text-ink-subtle">{{ $note('buttons') }}</p>
        </div>

        <x-ui.card>
            <div class="space-y-5">
                @foreach (['sm', 'md', 'lg'] as $size)
                    <div class="flex flex-wrap items-center gap-3">
                        @foreach (['primary', 'secondary', 'ghost', 'danger'] as $variant)
                            <x-ui.button :variant="$variant" :size="$size" icon="plus">
                                {{ ucfirst($variant) }}
                            </x-ui.button>
                        @endforeach
                    </div>
                @endforeach

                <div class="flex flex-wrap items-center gap-3 border-t border-line pt-5">
                    <x-ui.button :loading="true">{{ $label('button.loading') }}</x-ui.button>
                    <x-ui.button variant="secondary" :loading="true">{{ $label('button.loading') }}</x-ui.button>
                    <x-ui.button :disabled="true">{{ $label('button.disabled') }}</x-ui.button>
                    <x-ui.button variant="secondary" :disabled="true">{{ $label('button.disabled') }}</x-ui.button>
                    <x-ui.button variant="ghost" href="#" icon="download">{{ $label('button.link') }}</x-ui.button>
                    <x-ui.button variant="secondary" href="#" :disabled="true">{{ $label('button.inert_link') }}</x-ui.button>
                    <x-ui.button variant="secondary" trailing-icon="arrow-right">{{ $label('button.trailing') }}</x-ui.button>
                    <x-ui.button variant="ghost" icon="settings" aria-label="{{ $label('actions') }}" />
                </div>

                <x-ui.button :block="true" variant="secondary" icon="upload">{{ $label('button.block') }}</x-ui.button>
            </div>
        </x-ui.card>
    </section>

    {{-- Badges ---------------------------------------------------------- --}}
    <section id="badges" class="scroll-mt-28 space-y-4">
        <h2 class="text-h2">{{ $section('badges') }}</h2>

        <x-ui.card>
            <div class="space-y-4">
                <div class="flex flex-wrap items-center gap-3">
                    @foreach (['neutral', 'brand', 'success', 'warning', 'danger', 'info'] as $variant)
                        <x-ui.badge :variant="$variant">{{ $variant }}</x-ui.badge>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    @foreach (['neutral', 'brand', 'success', 'warning', 'danger', 'info'] as $variant)
                        <x-ui.badge :variant="$variant" :dot="true">{{ $variant }}</x-ui.badge>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.badge variant="success" icon="circle-check">{{ LimitStatus::Normal->label() }}</x-ui.badge>
                    <x-ui.badge variant="warning" icon="alert-triangle">{{ LimitStatus::NearMax->label() }}</x-ui.badge>
                    <x-ui.badge variant="danger" icon="circle-alert">{{ LimitStatus::Exceeded->label() }}</x-ui.badge>
                    <x-ui.badge variant="info" icon="info">{{ LimitStatus::UnderMin->label() }}</x-ui.badge>
                    <x-ui.badge variant="brand" size="sm">{{ $label('small') }}</x-ui.badge>
                </div>
            </div>
        </x-ui.card>
    </section>

    {{-- Stat cards ------------------------------------------------------ --}}
    <section id="stat_cards" class="scroll-mt-28 space-y-4">
        <div>
            <h2 class="text-h2">{{ $section('stat_cards') }}</h2>
            <p class="mt-1 text-caption text-ink-subtle">{{ $note('stat_cards') }}</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat-card :label="$demo('kpi_month')"
                            value="482310.25"
                            :money="true"
                            :change="12.4"
                            :change-label="$demo('vs_last_month')"
                            icon="wallet"
                            :invert="true"
                            :series="[12, 18, 14, 22, 19, 28, 31, 27, 35]" />

            <x-ui.stat-card :label="$demo('kpi_daily')"
                            value="15558.39"
                            :money="true"
                            :change="-4.2"
                            :change-label="$demo('vs_last_month')"
                            icon="banknote"
                            :invert="true"
                            :series="[30, 27, 28, 22, 24, 19, 21, 17, 16]" />

            <x-ui.stat-card :label="$demo('kpi_count')"
                            value="312"
                            :change="0"
                            icon="receipt"
                            :series="[8, 9, 9, 10, 9, 11, 10, 11, 11]" />

            <x-ui.stat-card :label="$demo('kpi_over')"
                            value="3"
                            :change="50.0"
                            :change-label="$demo('vs_last_month')"
                            icon="alert-triangle"
                            :invert="true" />
        </div>
    </section>

    {{-- Cards ----------------------------------------------------------- --}}
    <section id="cards" class="scroll-mt-28 space-y-4">
        <h2 class="text-h2">{{ $section('cards') }}</h2>

        <div class="grid gap-4 lg:grid-cols-3">
            <x-ui.card :title="$demo('card_title')" :subtitle="$demo('card_subtitle')" icon="folder-tree">
                <x-slot:actions>
                    <x-ui.button size="sm" variant="ghost" icon="pencil">{{ $label('edit') }}</x-ui.button>
                </x-slot:actions>

                <p class="text-body text-ink-muted">{{ $demo('card_body') }}</p>

                <x-slot:footer>{{ $demo('card_footer') }}</x-slot:footer>
            </x-ui.card>

            <x-ui.card :sheen="true" :title="$demo('card_sheen')" icon="chart-column">
                <p class="text-body text-ink-muted">{{ $demo('card_sheen_body') }}</p>
            </x-ui.card>

            <x-ui.card>
                <p class="text-body text-ink-muted">{{ $demo('card_body') }}</p>
            </x-ui.card>
        </div>
    </section>

    {{-- Form controls --------------------------------------------------- --}}
    <section id="forms" class="scroll-mt-28 space-y-4">
        <div>
            <h2 class="text-h2">{{ $section('forms') }}</h2>
            <p class="mt-1 text-caption text-ink-subtle">{{ $note('forms') }}</p>
        </div>

        <x-ui.card>
            <div class="grid gap-5 lg:grid-cols-2">
                <x-ui.input :label="$label('expense_name')" name="kit_name" :placeholder="$demo('name_placeholder')"
                            :hint="$demo('card_subtitle')" />

                <x-ui.input :label="$label('search')" name="kit_search" icon="search" placeholder="…" />

                <x-ui.input :label="$label('with_error')" name="kit_error" :value="$demo('invalid_value')"
                            :error="$demo('field_required')" :required="true" />

                <x-ui.money-input :label="$label('amount')" name="kit_amount" value="1250.50" />

                <x-ui.input :label="$label('small')" name="kit_small" size="sm" placeholder="sm" />

                <x-ui.input :label="$label('large')" name="kit_large" size="lg" placeholder="lg" />

                <x-ui.select :label="$label('category')"
                             name="kit_category"
                             placeholder="…"
                             :options="['1' => 'إيجارات', '2' => 'مرافق', '3' => 'رواتب', '4' => 'صيانة']"
                             selected="2" />

                <x-ui.select :label="$label('category')" name="kit_category_sm" size="sm"
                             :options="['1' => 'إيجارات', '2' => 'مرافق']" />

                <x-ui.date-picker :label="$label('spent_at')" name="kit_date" value="2026-10-21" />

                <x-ui.date-range :label="$label('period')" from="kit_from" to="kit_to"
                                 from-value="2026-10-01" to-value="2026-10-31" />

                <x-ui.input :label="$label('disabled_field')" name="kit_disabled" value="—" :disabled="true" />

                <x-ui.money-input :label="$label('amount')" name="kit_amount_disabled" value="0" :disabled="true" />

                <div class="lg:col-span-2">
                    <x-ui.textarea :label="$label('notes')" name="kit_notes" :rows="3" placeholder="…" />
                </div>

                <div class="space-y-4 lg:col-span-2">
                    <x-ui.toggle name="kit_toggle_on" label="يشمل البنود الفرعية"
                                 description="الحد يتحسب على البند وكل ما تحته." :checked="true" />
                    <x-ui.toggle name="kit_toggle_off" label="بند غير نشط"
                                 description="مش هيظهر في قوائم الإضافة السريعة." />
                    <x-ui.toggle name="kit_toggle_disabled" label="{{ $label('disabled_field') }}" :disabled="true" />
                </div>
            </div>
        </x-ui.card>
    </section>

    {{-- Table & pagination ---------------------------------------------- --}}
    <section id="table" class="scroll-mt-28 space-y-4">
        <div>
            <h2 class="text-h2">{{ $section('table') }}</h2>
            <p class="mt-1 text-caption text-ink-subtle">{{ $note('table') }}</p>
        </div>

        <x-ui.table :sort="request('sort', 'date')" :direction="request('direction', 'desc')">
            <x-slot:head>
                <x-ui.table.column field="name">{{ $label('columns.expense') }}</x-ui.table.column>
                <x-ui.table.column field="category">{{ $label('columns.category') }}</x-ui.table.column>
                <x-ui.table.column field="date">{{ $label('columns.date') }}</x-ui.table.column>
                <x-ui.table.column field="amount" :numeric="true">{{ $label('columns.amount') }}</x-ui.table.column>
                <x-ui.table.column align="end">{{ $label('columns.status') }}</x-ui.table.column>
            </x-slot:head>

            @foreach ($rows as $row)
                <x-ui.table.row>
                    <x-ui.table.cell>{{ $row['name'] }}</x-ui.table.cell>
                    <x-ui.table.cell :muted="true">{{ $row['category'] }}</x-ui.table.cell>
                    <x-ui.table.cell :muted="true" :numeric="true">{{ Format::date($row['date']) }}</x-ui.table.cell>
                    <x-ui.table.cell :numeric="true">{{ money($row['amount']) }}</x-ui.table.cell>
                    <x-ui.table.cell align="end">
                        <x-ui.badge :variant="$row['state']" :dot="true">{{ $row['state'] }}</x-ui.badge>
                    </x-ui.table.cell>
                </x-ui.table.row>
            @endforeach
        </x-ui.table>

        <x-ui.pagination :paginator="$paginator" />

        {{-- First page: the previous arrow has nowhere to go. --}}
        <x-ui.pagination :paginator="$firstPage" />

        <x-ui.table :zebra="false">
            <x-slot:head>
                <x-ui.table.column>{{ $label('columns.expense') }}</x-ui.table.column>
                <x-ui.table.column align="end">{{ $label('columns.amount') }}</x-ui.table.column>
            </x-slot:head>

            <x-ui.table.row>
                <x-ui.table.cell colspan="2" class="py-0">
                    <x-ui.empty-state :title="$demo('empty_title')"
                                      :description="$demo('empty_description')"
                                      icon="receipt"
                                      class="border-0" />
                </x-ui.table.cell>
            </x-ui.table.row>
        </x-ui.table>
    </section>

    {{-- Avatars, breadcrumbs, tooltips ---------------------------------- --}}
    <section id="identity" class="scroll-mt-28 space-y-4">
        <h2 class="text-h2">{{ $section('identity') }}</h2>

        <div class="grid gap-4 lg:grid-cols-3">
            <x-ui.card>
                <div class="flex items-center gap-3">
                    <x-ui.avatar name="أحمد أشرف" size="sm" />
                    <x-ui.avatar name="أحمد أشرف" />
                    <x-ui.avatar name="Xtreme Admin" size="lg" />
                    <x-ui.avatar name="Xtreme" :src="$portrait" size="lg" />
                </div>
            </x-ui.card>

            <x-ui.card>
                <x-ui.breadcrumbs :items="[
                    ['label' => __('common.dashboard'), 'url' => '#'],
                    ['label' => 'البنود', 'url' => '#'],
                    ['label' => 'إيجارات'],
                ]" />
            </x-ui.card>

            <x-ui.card>
                {{-- The caption on each button is the placement itself. --}}
                <div class="flex flex-wrap items-center gap-6">
                    @foreach ([
                        'top' => ['info', 'tooltip_limit', 'secondary'],
                        'bottom' => ['alert-triangle', 'tooltip_warning', 'ghost'],
                        'start' => ['info', 'tooltip_limit', 'ghost'],
                        'end' => ['info', 'tooltip_warning', 'ghost'],
                    ] as $placement => [$icon, $text, $variant])
                        <x-ui.tooltip :text="$demo($text)" :placement="$placement">
                            <x-ui.button size="sm" :variant="$variant" :icon="$icon">
                                {{ $placement }}
                            </x-ui.button>
                        </x-ui.tooltip>
                    @endforeach
                </div>
            </x-ui.card>
        </div>
    </section>

    {{-- Progress -------------------------------------------------------- --}}
    <section id="progress" class="scroll-mt-28 space-y-4">
        <div>
            <h2 class="text-h2">{{ $section('progress') }}</h2>
            <p class="mt-1 text-caption text-ink-subtle">{{ $note('progress') }}</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <x-ui.card>
                <x-ui.progress label="إيجارات" :value="42000" :max="100000" caption="42,000 / 100,000" />
            </x-ui.card>

            <x-ui.card>
                <x-ui.progress label="مرافق" :value="8600" :max="10000" caption="8,600 / 10,000" />
            </x-ui.card>

            <x-ui.card>
                <x-ui.progress label="صيانة" :value="10000" :max="10000" caption="10,000 / 10,000" />
            </x-ui.card>

            <x-ui.card>
                <x-ui.progress label="سفر" :value="17500" :max="10000" caption="17,500 / 10,000" />
            </x-ui.card>

            <x-ui.card>
                {{-- The domain's own verdict, obeyed rather than recomputed. --}}
                <x-ui.progress label="ضيافة" :value="1200" :max="20000" status="under_min"
                               caption="1,200 / 20,000" />
            </x-ui.card>

            <x-ui.card>
                <div class="space-y-4">
                    <x-ui.progress :value="60" :max="100" size="sm" :show-percent="false" />
                    <x-ui.progress :value="60" :max="100" size="md" :show-percent="false" />
                    <x-ui.progress :value="60" :max="100" size="lg" :show-percent="false" />
                </div>
            </x-ui.card>
        </div>
    </section>

    {{-- Alert banners --------------------------------------------------- --}}
    <section id="banners" class="scroll-mt-28 space-y-4">
        <h2 class="text-h2">{{ $section('banners') }}</h2>

        <div class="space-y-3">
            <x-ui.alert-banner variant="danger" :title="$demo('banner_over_title')">
                {{ $demo('banner_over_body') }}

                <x-slot:actions>
                    <x-ui.button size="sm" variant="secondary" icon="chart-column">
                        {{ $demo('banner_over_action') }}
                    </x-ui.button>
                </x-slot:actions>
            </x-ui.alert-banner>

            <x-ui.alert-banner variant="warning" :title="$demo('banner_near_title')" :dismissible="true">
                {{ $demo('banner_near_body') }}
            </x-ui.alert-banner>

            <x-ui.alert-banner variant="info">{{ $demo('banner_info') }}</x-ui.alert-banner>

            <x-ui.alert-banner variant="success">{{ $demo('banner_success') }}</x-ui.alert-banner>
        </div>
    </section>

    {{-- Overlays -------------------------------------------------------- --}}
    <section id="overlays" class="scroll-mt-28 space-y-4">
        <div>
            <h2 class="text-h2">{{ $section('overlays') }}</h2>
            <p class="mt-1 text-caption text-ink-subtle">{{ $note('overlays') }}</p>
        </div>

        <x-ui.card>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button data-dialog-open="kit-modal" icon="pencil">{{ $label('open_modal') }}</x-ui.button>

                <x-ui.button variant="secondary" data-dialog-open="kit-drawer-end" icon="panel-left-open">
                    {{ $label('open_drawer_end') }}
                </x-ui.button>

                <x-ui.button variant="secondary" data-dialog-open="kit-drawer-start" icon="panel-left-close">
                    {{ $label('open_drawer_start') }}
                </x-ui.button>

                <x-ui.button variant="secondary" data-dialog-open="command-palette" icon="search">{{ $label('open_palette') }}</x-ui.button>

                <x-ui.dropdown :label="$label('actions')" icon="ellipsis">
                    <x-ui.dropdown-item icon="pencil">{{ $label('edit') }}</x-ui.dropdown-item>
                    <x-ui.dropdown-item icon="download">{{ $label('export') }}</x-ui.dropdown-item>
                    <x-ui.dropdown-item icon="trash-2" variant="danger">{{ $label('delete') }}</x-ui.dropdown-item>
                </x-ui.dropdown>

                <x-ui.dropdown :label="$label('actions')" align="start" icon="filter">
                    <x-ui.dropdown-item icon="check">{{ $label('columns.date') }}</x-ui.dropdown-item>
                    <x-ui.dropdown-item icon="check">{{ $label('columns.amount') }}</x-ui.dropdown-item>
                </x-ui.dropdown>

                <x-ui.button variant="ghost" icon="circle-check"
                             onclick="window.toast(@js($demo('banner_success')), { variant: 'success' })">
                    {{ $label('toast_success') }}
                </x-ui.button>

                <x-ui.button variant="ghost" icon="circle-alert"
                             onclick="window.toast(@js($demo('banner_near_body')), { variant: 'danger' })">
                    {{ $label('toast_danger') }}
                </x-ui.button>
            </div>
        </x-ui.card>

        <x-ui.modal name="kit-modal" :title="$demo('modal_title')" :description="$demo('modal_description')">
            <div class="space-y-4">
                <x-ui.input :label="$label('expense_name')" name="modal_name" :placeholder="$demo('name_placeholder')" />
                <x-ui.money-input :label="$label('amount')" name="modal_amount" value="2500" />
            </div>

            <x-slot:footer>
                <x-ui.button variant="ghost" data-dialog-close>{{ $label('cancel') }}</x-ui.button>
                <x-ui.button icon="check">{{ $label('save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>

        @foreach (['end', 'start'] as $side)
            <x-ui.drawer :name="'kit-drawer-'.$side"
                         :side="$side"
                         :title="$demo('drawer_title')"
                         :description="$demo('drawer_description')">
                <div class="space-y-4">
                    <x-ui.progress :label="$demo('limit_usage')" :value="42000" :max="100000"
                                   caption="42,000 / 100,000" />

                    <x-ui.tabs :name="'kit-drawer-tabs-'.$side"
                               :tabs="['overview' => $demo('overview'), 'history' => $demo('history')]">
                        <x-ui.tabs.panel panel="overview">
                            <p class="text-body text-ink-muted">{{ $demo('overview_body') }}</p>
                        </x-ui.tabs.panel>

                        <x-ui.tabs.panel panel="history">
                            <p class="text-body text-ink-muted">{{ $demo('history_body') }}</p>
                        </x-ui.tabs.panel>
                    </x-ui.tabs>
                </div>

                <x-slot:footer>
                    <x-ui.button variant="ghost" data-dialog-close>{{ __('common.close') }}</x-ui.button>
                </x-slot:footer>
            </x-ui.drawer>
        @endforeach
    </section>

    {{-- Tabs ------------------------------------------------------------ --}}
    <section id="tabs" class="scroll-mt-28 space-y-4">
        <h2 class="text-h2">{{ $section('tabs') }}</h2>

        <x-ui.card>
            <x-ui.tabs name="kit-tabs"
                       :tabs="['month' => $demo('tab_month'), 'quarter' => $demo('tab_quarter'), 'year' => $demo('tab_year')]"
                       active="month">
                <x-ui.tabs.panel panel="month">
                    <p class="text-body text-ink-muted">{{ $demo('tab_month_body') }}</p>
                </x-ui.tabs.panel>

                <x-ui.tabs.panel panel="quarter">
                    <p class="text-body text-ink-muted">{{ $demo('tab_quarter_body') }}</p>
                </x-ui.tabs.panel>

                <x-ui.tabs.panel panel="year">
                    <p class="text-body text-ink-muted">{{ $demo('tab_year_body') }}</p>
                </x-ui.tabs.panel>
            </x-ui.tabs>
        </x-ui.card>
    </section>

    {{-- Charts ---------------------------------------------------------- --}}
    <section id="charts" class="scroll-mt-28 space-y-4">
        <div>
            <h2 class="text-h2">{{ $section('charts') }}</h2>
            <p class="mt-1 text-caption text-ink-subtle">{{ $note('charts') }}</p>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card :title="$demo('chart_monthly')">
                <x-ui.chart type="area"
                            :height="260"
                            :currency="true"
                            :series="[['name' => $demo('kpi_month'), 'data' => [310, 420, 380, 510, 470, 620, 580, 640, 700]]]"
                            :categories="['02', '03', '04', '05', '06', '07', '08', '09', '10']" />
            </x-ui.card>

            <x-ui.card :title="$demo('chart_top')">
                <x-ui.chart type="bar"
                            :height="260"
                            :series="[['name' => $demo('kpi_month'), 'data' => [700, 520, 410, 260, 180]]]"
                            :categories="['رواتب', 'إيجارات', 'تشغيل', 'صيانة', 'ضيافة']" />
            </x-ui.card>

            <x-ui.card :title="$demo('chart_trend')">
                <x-ui.chart type="line"
                            :height="240"
                            :series="[
                                ['name' => $demo('kpi_daily'), 'data' => [12, 14, 13, 17, 16, 19, 18]],
                                ['name' => $demo('kpi_count'), 'data' => [8, 9, 11, 10, 12, 13, 12]],
                            ]"
                            :categories="['Sa', 'Su', 'Mo', 'Tu', 'We', 'Th', 'Fr']" />
            </x-ui.card>

            <x-ui.card :title="$demo('chart_share')">
                <x-ui.chart type="donut"
                            :height="240"
                            :series="[700, 520, 410, 260]"
                            :options="['labels' => ['رواتب', 'إيجارات', 'تشغيل', 'صيانة']]" />
            </x-ui.card>
        </div>
    </section>

    {{-- Tree, empty state, skeleton -------------------------------------- --}}
    <section id="structure" class="scroll-mt-28 space-y-4">
        <h2 class="text-h2">{{ $section('structure') }}</h2>

        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card :title="$demo('tree_title')">
                <x-ui.tree-item label="مصروفات ثابتة" :depth="0" :branch="true" :open="true" icon="folder-tree">
                    <x-slot:meta>128,400</x-slot:meta>

                    <x-ui.tree-item label="إيجارات" :depth="1" :branch="true" :open="true" icon="tag">
                        <x-slot:meta>100,000</x-slot:meta>

                        <x-ui.tree-item label="إيجار المقر" :depth="2" href="#">
                            <x-slot:meta>45,000</x-slot:meta>
                        </x-ui.tree-item>

                        <x-ui.tree-item label="إيجار المخزن" :depth="2" href="#">
                            <x-slot:meta>55,000</x-slot:meta>
                        </x-ui.tree-item>
                    </x-ui.tree-item>

                    <x-ui.tree-item label="اشتراكات" :depth="1" href="#" icon="tag">
                        <x-slot:meta>28,400</x-slot:meta>
                    </x-ui.tree-item>
                </x-ui.tree-item>
            </x-ui.card>

            <div class="space-y-4">
                <x-ui.empty-state :title="$demo('empty_title')"
                                  :description="$demo('empty_description')"
                                  icon="receipt">
                    <x-slot:actions>
                        <x-ui.button size="sm" icon="plus">{{ $demo('empty_add') }}</x-ui.button>
                        <x-ui.button size="sm" variant="ghost" icon="filter">{{ $demo('empty_clear') }}</x-ui.button>
                    </x-slot:actions>
                </x-ui.empty-state>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.card>
                        <div class="space-y-4">
                            <x-ui.skeleton variant="text" :lines="3" />

                            <div class="flex items-center gap-3">
                                <x-ui.skeleton variant="circle" />
                                <x-ui.skeleton variant="line" width="40%" />
                            </div>
                        </div>
                    </x-ui.card>

                    <x-ui.skeleton variant="card" />
                </div>
            </div>
        </div>
    </section>

    {{-- Icons ------------------------------------------------------------ --}}
    <section id="icons" class="scroll-mt-28 space-y-4">
        <div>
            <h2 class="text-h2">{{ $section('icons') }}</h2>
            <p class="mt-1 text-caption text-ink-subtle">{{ $note('icons', ['count' => count(Icon::available())]) }}</p>
        </div>

        <x-ui.card>
            <div class="grid grid-cols-6 gap-3 sm:grid-cols-10 xl:grid-cols-12">
                @foreach (Icon::available() as $icon)
                    <div class="flex items-center justify-center rounded-control border border-line p-2 text-ink-muted"
                         title="{{ $icon }}">
                        <x-ui.icon :name="$icon" :size="18" />
                    </div>
                @endforeach
            </div>
        </x-ui.card>
    </section>
@endsection
