@extends('layouts.showcase')

@section('title', 'UI Kit')

@php
    use Illuminate\Pagination\LengthAwarePaginator;

    $paginator = new LengthAwarePaginator(range(1, 15), 128, 15, 3, [
        'path' => url('ui-kit'),
        'pageName' => 'page',
    ]);

    $rows = [
        ['name' => 'إيجار المقر', 'category' => 'ثابتة', 'date' => '2026-10-02', 'amount' => '45,000.00', 'state' => 'danger'],
        ['name' => 'اشتراك الإنترنت', 'category' => 'تشغيلية', 'date' => '2026-10-05', 'amount' => '1,850.50', 'state' => 'success'],
        ['name' => 'صيانة السيارات', 'category' => 'متغيرة', 'date' => '2026-10-11', 'amount' => '12,300.75', 'state' => 'warning'],
        ['name' => 'رواتب الفريق', 'category' => 'ثابتة', 'date' => '2026-10-28', 'amount' => '310,000.00', 'state' => 'info'],
    ];
@endphp

@section('content')
    {{-- Buttons -------------------------------------------------------- --}}
    <section class="space-y-4">
        <h2 class="text-h2">Buttons</h2>

        <x-ui.card>
            <div class="space-y-5">
                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.button>Primary</x-ui.button>
                    <x-ui.button variant="secondary">Secondary</x-ui.button>
                    <x-ui.button variant="ghost">Ghost</x-ui.button>
                    <x-ui.button variant="danger">Danger</x-ui.button>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.button size="sm" icon="plus">Small</x-ui.button>
                    <x-ui.button size="md" icon="plus">Medium</x-ui.button>
                    <x-ui.button size="lg" icon="plus">Large</x-ui.button>
                    <x-ui.button variant="secondary" trailing-icon="arrow-right">With trailing</x-ui.button>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.button :loading="true">Loading</x-ui.button>
                    <x-ui.button variant="secondary" :disabled="true">Disabled</x-ui.button>
                    <x-ui.button variant="ghost" href="#" icon="download">As a link</x-ui.button>
                </div>

                <x-ui.button :block="true" variant="secondary" icon="upload">Block</x-ui.button>
            </div>
        </x-ui.card>
    </section>

    {{-- Badges --------------------------------------------------------- --}}
    <section class="space-y-4">
        <h2 class="text-h2">Badges</h2>

        <x-ui.card>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.badge>Neutral</x-ui.badge>
                <x-ui.badge variant="brand" :dot="true">Brand</x-ui.badge>
                <x-ui.badge variant="success" icon="circle-check">تحت الحد</x-ui.badge>
                <x-ui.badge variant="warning" :dot="true">قارب على الحد</x-ui.badge>
                <x-ui.badge variant="danger" icon="circle-alert">تجاوز الحد</x-ui.badge>
                <x-ui.badge variant="info" size="sm">Small</x-ui.badge>
            </div>
        </x-ui.card>
    </section>

    {{-- Stat cards ----------------------------------------------------- --}}
    <section class="space-y-4">
        <h2 class="text-h2">Stat cards</h2>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat-card label="مصروفات الشهر"
                            value="482,310.25"
                            :change="12.4"
                            change-label="عن الشهر الماضي"
                            icon="wallet"
                            :invert="true"
                            :series="[12, 18, 14, 22, 19, 28, 31, 27, 35]" />

            <x-ui.stat-card label="متوسط اليوم"
                            value="15,558.39"
                            :change="-4.2"
                            change-label="عن الشهر الماضي"
                            icon="banknote"
                            :invert="true"
                            :series="[30, 27, 28, 22, 24, 19, 21, 17, 16]" />

            <x-ui.stat-card label="عدد العمليات"
                            value="312"
                            :change="0"
                            icon="receipt"
                            :series="[8, 9, 9, 10, 9, 11, 10, 11, 11]" />

            <x-ui.stat-card label="بنود تجاوزت حدّها"
                            value="3"
                            :change="50.0"
                            change-label="عن الشهر الماضي"
                            icon="alert-triangle"
                            :invert="true" />
        </div>
    </section>

    {{-- Cards ---------------------------------------------------------- --}}
    <section class="space-y-4">
        <h2 class="text-h2">Cards</h2>

        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="بطاقة بترويسة"
                       subtitle="عنوان فرعي يشرح الغرض"
                       icon="folder-tree">
                <x-slot:actions>
                    <x-ui.button size="sm" variant="ghost" icon="pencil">تعديل</x-ui.button>
                </x-slot:actions>

                <p class="text-body text-ink-muted">
                    المحتوى يقعد هنا. البطاقة بتاخد الحشو من توكن المسافات، والزوايا من توكن البطاقات.
                </p>

                <x-slot:footer>آخر تحديث اليوم</x-slot:footer>
            </x-ui.card>

            <x-ui.card :sheen="true" title="بطاقة بتدرّج داخلي" icon="chart-column">
                <p class="text-body text-ink-muted">نفس البطاقة بلمسة التدرّج الخافت المستخدمة في بطاقات المؤشرات.</p>
            </x-ui.card>
        </div>
    </section>

    {{-- Form controls -------------------------------------------------- --}}
    <section class="space-y-4">
        <h2 class="text-h2">Form controls</h2>

        <x-ui.card>
            <div class="grid gap-5 lg:grid-cols-2">
                <x-ui.input label="اسم المصروف" name="kit_name" placeholder="مثال: إيجار المقر"
                            hint="الاسم الظاهر في الجداول والتقارير" />

                <x-ui.input label="بحث" name="kit_search" icon="search" placeholder="ابحث في المصروفات" />

                <x-ui.input label="حقل فيه خطأ" name="kit_error" value="قيمة غير صالحة"
                            error="هذا الحقل مطلوب." :required="true" />

                <x-ui.money-input label="المبلغ" name="kit_amount" value="1250.50"
                                  hint="الرقم دايماً من اليسار لليمين" />

                <x-ui.select label="البند"
                             name="kit_category"
                             placeholder="اختر بنداً"
                             :options="['1' => 'إيجارات', '2' => 'مرافق', '3' => 'رواتب', '4' => 'صيانة']"
                             selected="2" />

                <x-ui.date-picker label="تاريخ الصرف" name="kit_date" value="2026-10-21" />

                <x-ui.date-range label="الفترة" from="kit_from" to="kit_to"
                                 from-value="2026-10-01" to-value="2026-10-31" />

                <x-ui.input label="حقل معطّل" name="kit_disabled" value="غير متاح" :disabled="true" />

                <div class="lg:col-span-2">
                    <x-ui.textarea label="ملاحظات" name="kit_notes" :rows="3" placeholder="أي تفاصيل إضافية" />
                </div>

                <div class="space-y-4 lg:col-span-2">
                    <x-ui.toggle name="kit_toggle_on" label="يشمل البنود الفرعية"
                                 description="الحد يتحسب على البند وكل ما تحته." :checked="true" />
                    <x-ui.toggle name="kit_toggle_off" label="بند غير نشط"
                                 description="مش هيظهر في قوائم الإضافة السريعة." />
                    <x-ui.toggle name="kit_toggle_disabled" label="خيار معطّل" :disabled="true" />
                </div>
            </div>
        </x-ui.card>
    </section>

    {{-- Table ---------------------------------------------------------- --}}
    <section class="space-y-4">
        <h2 class="text-h2">Table &amp; pagination</h2>

        <x-ui.table :sort="request('sort', 'date')" :direction="request('direction', 'desc')">
            <x-slot:head>
                <x-ui.table.column field="name">المصروف</x-ui.table.column>
                <x-ui.table.column field="category">البند</x-ui.table.column>
                <x-ui.table.column field="date">التاريخ</x-ui.table.column>
                <x-ui.table.column field="amount" :numeric="true">المبلغ</x-ui.table.column>
                <x-ui.table.column align="end">الحالة</x-ui.table.column>
            </x-slot:head>

            @foreach ($rows as $row)
                <x-ui.table.row>
                    <x-ui.table.cell>{{ $row['name'] }}</x-ui.table.cell>
                    <x-ui.table.cell :muted="true">{{ $row['category'] }}</x-ui.table.cell>
                    <x-ui.table.cell :muted="true" :numeric="true">{{ $row['date'] }}</x-ui.table.cell>
                    <x-ui.table.cell :numeric="true">{{ $row['amount'] }}</x-ui.table.cell>
                    <x-ui.table.cell align="end">
                        <x-ui.badge :variant="$row['state']" :dot="true">{{ $row['state'] }}</x-ui.badge>
                    </x-ui.table.cell>
                </x-ui.table.row>
            @endforeach
        </x-ui.table>

        <x-ui.pagination :paginator="$paginator" />
    </section>

    {{-- Avatars, breadcrumbs, icons ------------------------------------ --}}
    <section class="space-y-4">
        <h2 class="text-h2">Avatars, breadcrumbs &amp; icons</h2>

        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="Avatars">
                <div class="flex items-center gap-3">
                    <x-ui.avatar name="أحمد أشرف" size="sm" />
                    <x-ui.avatar name="أحمد أشرف" />
                    <x-ui.avatar name="Xtreme Admin" size="lg" />
                </div>
            </x-ui.card>

            <x-ui.card title="Breadcrumbs">
                <x-ui.breadcrumbs :items="[
                    ['label' => 'لوحة التحكم', 'url' => '#'],
                    ['label' => 'البنود', 'url' => '#'],
                    ['label' => 'إيجارات'],
                ]" />
            </x-ui.card>
        </div>

        <x-ui.card title="Icons" :subtitle="count(\App\Support\Icon::available()).' أيقونة من Lucide، كلها inline'">
            <div class="grid grid-cols-6 gap-3 sm:grid-cols-10 xl:grid-cols-14">
                @foreach (\App\Support\Icon::available() as $icon)
                    <div class="flex items-center justify-center rounded-control border border-line p-2 text-ink-muted"
                         title="{{ $icon }}">
                        <x-ui.icon :name="$icon" :size="18" />
                    </div>
                @endforeach
            </div>
        </x-ui.card>
    </section>
@endsection
