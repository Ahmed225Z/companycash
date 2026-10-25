<?php

/*
| Copy for the development-only component gallery.
|
| It lives in a language file like everything else so the kit itself can be
| read in both languages — which is the only way to review a component the
| four ways it has to work. Sample values (expense names, category names)
| stay Arabic on purpose: they stand in for data, and the data in this
| system is Arabic whichever language the interface is wearing.
*/

return [
    'title' => 'دليل المكوّنات',
    'subtitle' => 'مرجع بصري — بيئة التطوير فقط',
    'direction' => 'الاتجاه',
    'contents' => 'المحتويات',

    'sections' => [
        'palette' => 'الألوان والأسطح',
        'typography' => 'التايبوغرافي',
        'formatting' => 'الأرقام والتواريخ',
        'buttons' => 'الأزرار',
        'badges' => 'الشارات',
        'stat_cards' => 'بطاقات المؤشرات',
        'cards' => 'البطاقات',
        'forms' => 'حقول الإدخال',
        'table' => 'الجداول والتصفّح',
        'identity' => 'الصور والمسار والتلميحات',
        'progress' => 'أشرطة الاستهلاك',
        'banners' => 'لافتات التنبيه',
        'overlays' => 'الطبقات العائمة',
        'tabs' => 'التبويبات',
        'charts' => 'الرسوم البيانية',
        'structure' => 'الشجرة والحالات الفارغة',
        'icons' => 'الأيقونات',
    ],

    'notes' => [
        'palette' => 'كل لون هنا توكن — مفيش hex مكتوب في أي Blade.',
        'typography' => 'الخط بيتبدّل مع اللغة، والأرقام tabular في الاتنين.',
        'formatting' => 'كل مبلغ وتاريخ في النظام بيتكتب من مكان واحد، والإعدادات تحت بتتحكم في شكله.',
        'buttons' => 'أربع نوايا في ثلاثة أحجام، مع الأيقونات وحالتي التحميل والتعطيل.',
        'stat_cards' => 'السهم بيتبع الرقم، واللون بيتبع معنى الرقم.',
        'forms' => 'كل حقل بياخد نفس الكروم، والخطأ بيلاقي نفسه بالاسم.',
        'table' => 'رأس ثابت، صفوف مخطّطة، وأعمدة قابلة للفرز.',
        'progress' => 'اللون من حالة الحد لو اتبعتت، وإلا من النسبة.',
        'overlays' => 'كلها <dialog> أصلي: Esc بيقفل، والفوكس محبوس جوه.',
        'charts' => 'بيقرا ألوانه من التوكنز، وبيقلب محوره مع الاتجاه.',
        'icons' => ':count أيقونة من Lucide، كلها inline.',
    ],

    'labels' => [
        'variants' => 'الأنواع',
        'sizes' => 'الأحجام',
        'states' => 'الحالات',
        'with_icons' => 'مع أيقونات',
        'surfaces' => 'الأسطح',
        'semantics' => 'الدلالات',
        'brand' => 'البراند',
        'radii' => 'الزوايا',
        'shadows' => 'الظلال',

        'money' => 'مبلغ',
        'money_zero' => 'صفر',
        'money_negative' => 'مبلغ سالب',
        'money_large' => 'مبلغ كبير (مختصر)',
        'count_large' => 'عدد كبير (مختصر)',
        'date_short' => 'تاريخ مختصر',
        'date_medium' => 'تاريخ',
        'date_long' => 'تاريخ مطوّل',
        'date_month' => 'شهر وسنة',
        'date_time' => 'تاريخ ووقت',

        'expense_name' => 'اسم المصروف',
        'search' => 'بحث',
        'with_error' => 'حقل فيه خطأ',
        'amount' => 'المبلغ',
        'category' => 'البند',
        'spent_at' => 'تاريخ الصرف',
        'period' => 'الفترة',
        'disabled_field' => 'حقل معطّل',
        'notes' => 'ملاحظات',
        'small' => 'صغير',
        'large' => 'كبير',

        'open_palette' => '⌘K',
        'open_modal' => 'افتح مودال',
        'open_drawer_end' => 'درج من النهاية',
        'open_drawer_start' => 'درج من البداية',
        'actions' => 'إجراءات',
        'edit' => 'تعديل',
        'export' => 'تصدير',
        'delete' => 'حذف',
        'cancel' => 'إلغاء',
        'save' => 'حفظ',
        'button' => [
            'loading' => 'جاري التحميل',
            'disabled' => 'موقوف',
            'link' => 'رابط',
            'inert_link' => 'رابط موقوف',
            'trailing' => 'أيقونة في النهاية',
            'block' => 'بعرض كامل',
        ],

        'toast_success' => 'toast ناجح',
        'toast_danger' => 'toast خطر',

        'columns' => [
            'expense' => 'المصروف',
            'category' => 'البند',
            'date' => 'التاريخ',
            'amount' => 'المبلغ',
            'status' => 'الحالة',
        ],
    ],

    'demo' => [
        'card_title' => 'بطاقة بترويسة',
        'card_subtitle' => 'عنوان فرعي يشرح الغرض',
        'card_body' => 'المحتوى يقعد هنا. البطاقة بتاخد الحشو من توكن المسافات، والزوايا من توكن البطاقات.',
        'card_footer' => 'آخر تحديث اليوم',
        'card_sheen' => 'بطاقة بتدرّج داخلي',
        'card_sheen_body' => 'نفس البطاقة بلمسة التدرّج الخافت المستخدمة في بطاقات المؤشرات.',

        'kpi_month' => 'مصروفات الشهر',
        'kpi_daily' => 'متوسط اليوم',
        'kpi_count' => 'عدد العمليات',
        'kpi_over' => 'بنود تجاوزت حدّها',
        'vs_last_month' => 'عن الشهر الماضي',

        'modal_title' => 'مصروف جديد',
        'modal_description' => 'كل الحقول مطلوبة إلا الملاحظات.',
        'drawer_title' => 'تفاصيل البند',
        'drawer_description' => 'إيجارات — بند ثابت',
        'limit_usage' => 'استهلاك الحد',
        'overview' => 'نظرة عامة',
        'history' => 'السجل',
        'overview_body' => 'بند ثابت بحد شهري، بيشمل البنود اللي تحته.',
        'history_body' => 'آخر تعديل اليوم الساعة 11:02.',

        'banner_over_title' => 'بندان تجاوزا الحد الشهري',
        'banner_over_body' => '«سفر» تجاوز بـ 75%، و«ضيافة» تجاوز بـ 12%. الحفظ ما اتمنعش — التحذير للعلم فقط.',
        'banner_over_action' => 'راجع البنود',
        'banner_near_title' => 'بند قارب على حدّه',
        'banner_near_body' => '«مرافق» وصل 86% من الحد الشهري.',
        'banner_info' => 'آخر استيراد تم اليوم الساعة 09:14 — 312 صف.',
        'banner_success' => 'اتحفظ المصروف بنجاح.',

        'tab_month' => 'الشهر',
        'tab_quarter' => 'الربع',
        'tab_year' => 'السنة',
        'tab_month_body' => 'بيانات الشهر الحالي. جرّب الأسهم بالكيبورد.',
        'tab_quarter_body' => 'بيانات الربع الحالي.',
        'tab_year_body' => 'بيانات السنة المالية.',

        'chart_monthly' => 'المصروفات الشهرية',
        'chart_top' => 'أعلى البنود',
        'chart_share' => 'نصيب كل بند',
        'chart_trend' => 'اتجاه المتوسط اليومي',

        'tree_title' => 'شجرة البنود',
        'empty_title' => 'مفيش مصروفات في الفترة دي',
        'empty_description' => 'غيّر الفترة الزمنية أو ضيف أول مصروف.',
        'empty_add' => 'مصروف جديد',
        'empty_clear' => 'امسح الفلاتر',

        // The type specimen is deliberately bilingual in both files: it is
        // showing the Arabic and Latin faces side by side, not being read.
        'specimen' => 'المصروفات الشهرية — Monthly spending',
        'name_placeholder' => 'مثال: إيجار المقر',
        'invalid_value' => 'قيمة غير صالحة',
        'field_required' => 'هذا الحقل مطلوب.',

        'tooltip_limit' => 'الحد بيتحسب على البند وكل ما تحته',
        'tooltip_warning' => 'التحذير لا يمنع الحفظ أبداً',
    ],
];
