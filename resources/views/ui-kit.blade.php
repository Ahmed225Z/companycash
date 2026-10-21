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

    {{-- Progress ------------------------------------------------------- --}}
    <section class="space-y-4">
        <h2 class="text-h2">Progress</h2>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.card>
                <x-ui.progress label="إيجارات" :value="42000" :max="100000" caption="42,000 من 100,000" />
            </x-ui.card>

            <x-ui.card>
                <x-ui.progress label="مرافق" :value="8600" :max="10000" caption="8,600 من 10,000" />
            </x-ui.card>

            <x-ui.card>
                <x-ui.progress label="صيانة" :value="10000" :max="10000" caption="10,000 من 10,000" />
            </x-ui.card>

            <x-ui.card>
                <x-ui.progress label="سفر" :value="17500" :max="10000" caption="17,500 من 10,000" />
            </x-ui.card>

            <x-ui.card>
                {{-- The domain's own verdict, obeyed rather than recomputed. --}}
                <x-ui.progress label="ضيافة (تحت الحد الأدنى)"
                               :value="1200"
                               :max="20000"
                               status="under_min"
                               caption="1,200 من 20,000 — الحد الأدنى 5,000" />
            </x-ui.card>
        </div>
    </section>

    {{-- Alert banners -------------------------------------------------- --}}
    <section class="space-y-4">
        <h2 class="text-h2">Alert banners</h2>

        <div class="space-y-3">
            <x-ui.alert-banner variant="danger" title="بندان تجاوزا الحد الشهري">
                «سفر» تجاوز بـ 75%، و«ضيافة» تجاوز بـ 12%. الحفظ ما اتمنعش — التحذير للعلم فقط.

                <x-slot:actions>
                    <x-ui.button size="sm" variant="secondary" icon="chart-column">راجع البنود</x-ui.button>
                </x-slot:actions>
            </x-ui.alert-banner>

            <x-ui.alert-banner variant="warning" title="بند قارب على حدّه" :dismissible="true">
                «مرافق» وصل 86% من الحد الشهري.
            </x-ui.alert-banner>

            <x-ui.alert-banner variant="info">آخر استيراد تم اليوم الساعة 09:14 — 312 صف.</x-ui.alert-banner>

            <x-ui.alert-banner variant="success">اتحفظ المصروف بنجاح.</x-ui.alert-banner>
        </div>
    </section>

    {{-- Overlays ------------------------------------------------------- --}}
    <section class="space-y-4">
        <h2 class="text-h2">Modal, drawer, dropdown &amp; toast</h2>

        <x-ui.card>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button data-dialog-open="kit-modal" icon="pencil">افتح مودال</x-ui.button>
                <x-ui.button variant="secondary" data-dialog-open="kit-drawer" icon="panel-left-open">افتح درج</x-ui.button>
                <x-ui.button variant="secondary" data-dialog-open="command-palette" icon="search">⌘K</x-ui.button>

                <x-ui.dropdown label="إجراءات" icon="ellipsis">
                    <x-ui.dropdown-item icon="pencil">تعديل</x-ui.dropdown-item>
                    <x-ui.dropdown-item icon="download">تصدير</x-ui.dropdown-item>
                    <x-ui.dropdown-item icon="trash-2" variant="danger">حذف</x-ui.dropdown-item>
                </x-ui.dropdown>

                <x-ui.button variant="ghost" icon="bell"
                             onclick="window.toast('اتحفظ المصروف بنجاح.', { variant: 'success' })">
                    toast ناجح
                </x-ui.button>

                <x-ui.button variant="ghost" icon="alert-triangle"
                             onclick="window.toast('البند تجاوز حدّه الشهري.', { variant: 'danger' })">
                    toast خطر
                </x-ui.button>
            </div>
        </x-ui.card>

        <x-ui.modal name="kit-modal" title="مصروف جديد" description="كل الحقول مطلوبة إلا الملاحظات.">
            <div class="space-y-4">
                <x-ui.input label="اسم المصروف" name="modal_name" placeholder="مثال: إيجار المقر" />
                <x-ui.money-input label="المبلغ" name="modal_amount" value="2500" />
            </div>

            <x-slot:footer>
                <x-ui.button variant="ghost" data-dialog-close>إلغاء</x-ui.button>
                <x-ui.button icon="check">حفظ</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>

        <x-ui.drawer name="kit-drawer" title="تفاصيل البند" description="إيجارات — بند ثابت">
            <div class="space-y-4">
                <x-ui.progress label="استهلاك الحد" :value="42000" :max="100000" caption="42,000 من 100,000" />

                <x-ui.tabs name="kit-drawer-tabs" :tabs="['overview' => 'نظرة عامة', 'history' => 'السجل']">
                    <x-ui.tabs.panel panel="overview">
                        <p class="text-body text-ink-muted">بند ثابت بحد شهري، بيشمل البنود اللي تحته.</p>
                    </x-ui.tabs.panel>

                    <x-ui.tabs.panel panel="history">
                        <p class="text-body text-ink-muted">آخر تعديل اليوم الساعة 11:02.</p>
                    </x-ui.tabs.panel>
                </x-ui.tabs>
            </div>

            <x-slot:footer>
                <x-ui.button variant="ghost" data-dialog-close>إغلاق</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    </section>

    {{-- Tabs ----------------------------------------------------------- --}}
    <section class="space-y-4">
        <h2 class="text-h2">Tabs</h2>

        <x-ui.card>
            <x-ui.tabs name="kit-tabs" :tabs="['month' => 'الشهر', 'quarter' => 'الربع', 'year' => 'السنة']" active="month">
                <x-ui.tabs.panel panel="month">
                    <p class="text-body text-ink-muted">بيانات الشهر الحالي. جرّب الأسهم بالكيبورد.</p>
                </x-ui.tabs.panel>

                <x-ui.tabs.panel panel="quarter">
                    <p class="text-body text-ink-muted">بيانات الربع الحالي.</p>
                </x-ui.tabs.panel>

                <x-ui.tabs.panel panel="year">
                    <p class="text-body text-ink-muted">بيانات السنة المالية.</p>
                </x-ui.tabs.panel>
            </x-ui.tabs>
        </x-ui.card>
    </section>

    {{-- Charts --------------------------------------------------------- --}}
    <section class="space-y-4">
        <h2 class="text-h2">Charts</h2>

        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="المصروفات الشهرية" subtitle="بيبدّل ثيمه مع الوضع، وبيقلب المحور مع الاتجاه">
                <x-ui.chart type="area"
                            :height="260"
                            :currency="true"
                            :series="[['name' => 'المصروفات', 'data' => [310, 420, 380, 510, 470, 620, 580, 640, 700]]]"
                            :categories="['فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر']" />
            </x-ui.card>

            <x-ui.card title="أعلى البنود" subtitle="عمودي، بنفس التوكنز">
                <x-ui.chart type="bar"
                            :height="260"
                            :series="[['name' => 'الإجمالي', 'data' => [700, 520, 410, 260, 180]]]"
                            :categories="['رواتب', 'إيجارات', 'تشغيل', 'صيانة', 'ضيافة']" />
            </x-ui.card>
        </div>
    </section>

    {{-- Tree, empty state, skeleton, tooltip ---------------------------- --}}
    <section class="space-y-4">
        <h2 class="text-h2">Tree, empty state, skeleton &amp; tooltip</h2>

        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="شجرة البنود">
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
                <x-ui.empty-state title="مفيش مصروفات في الفترة دي"
                                  description="غيّر الفترة الزمنية أو ضيف أول مصروف."
                                  icon="receipt">
                    <x-slot:actions>
                        <x-ui.button size="sm" icon="plus">مصروف جديد</x-ui.button>
                        <x-ui.button size="sm" variant="ghost" icon="filter">امسح الفلاتر</x-ui.button>
                    </x-slot:actions>
                </x-ui.empty-state>

                <x-ui.card title="Skeleton">
                    <div class="space-y-4">
                        <x-ui.skeleton variant="text" :lines="3" />

                        <div class="flex items-center gap-3">
                            <x-ui.skeleton variant="circle" />
                            <x-ui.skeleton variant="line" width="40%" />
                        </div>
                    </div>
                </x-ui.card>

                <x-ui.card title="Tooltip">
                    <div class="flex items-center gap-6">
                        <x-ui.tooltip text="الحد بيتحسب على البند وكل ما تحته">
                            <x-ui.button size="sm" variant="secondary" icon="info">فوق</x-ui.button>
                        </x-ui.tooltip>

                        <x-ui.tooltip text="التحذير لا يمنع الحفظ أبداً" placement="bottom">
                            <x-ui.button size="sm" variant="ghost" icon="alert-triangle">تحت</x-ui.button>
                        </x-ui.tooltip>
                    </div>
                </x-ui.card>
            </div>
        </div>
    </section>
@endsection
