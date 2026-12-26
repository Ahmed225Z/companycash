<?php

/*
| The dashboard. Every line here names something AnalyticsService actually
| returns — the KPI cards, the charts, the pace figures and the lists — so
| the screen built in P7 has nothing left to invent.
*/

return [
    'title' => 'لوحة التحكم',
    'subtitle' => 'صورة كاملة لمصروفات :company في الفترة المختارة.',

    'range' => [
        'label' => 'الفترة',
        'applied' => 'من :from إلى :to',
        'against' => 'مقارنة بالفترة من :from إلى :to',
        'open' => 'مفتوح',
    ],

    /*
    | The one widget that reads the period filter directly, and the first
    | thing on the screen to do so.
    */
    'snapshot' => [
        'title' => 'الفترة المختارة',
        'total' => 'إجمالي المصروفات',
    ],

    'kpi' => [
        'today' => 'مصروف اليوم',
        'month' => 'مصروف الشهر',
        'year' => 'مصروف السنة',
        'projection' => 'التوقع لنهاية الشهر',
        'vs_yesterday' => 'مقارنة بأمس',
        'vs_last_month' => 'مقارنة بالشهر الماضي',
        'vs_last_year' => 'مقارنة بالسنة الماضية',
    ],

    'change' => [
        'no_baseline' => 'لا توجد فترة سابقة للمقارنة',
    ],

    'metrics' => [
        'monthly_average' => 'المتوسط الشهري',
        'operations' => 'عدد العمليات',
        'yesterday' => 'مصروف أمس',
        'week' => 'مصروف الأسبوع الحالي',
        'all_time' => 'الإجمالي منذ البداية',
        'daily_average' => 'المتوسط اليومي هذا الشهر',
        'average_transaction' => 'متوسط العملية الواحدة',
        'days_remaining' => 'الأيام المتبقية في الشهر',
        'allowance' => 'المتاح من الحد الشهري',
        'before' => 'الفترة السابقة :amount',
        'overspend' => 'المتوقع تجاوز الحد بمبلغ :amount',
    ],

    'charts' => [
        'trend' => 'تطوّر الإنفاق',
        'span' => 'المدى المعروض',
        'span_hint' => 'مفيش مصروفات في المدى ده ولا في اللي قبله.',
        'series_current' => 'الإنفاق',
        'series_previous' => 'المدى السابق',
        'against_span' => 'مقارنة بالمدى من :from إلى :to',
        'distribution' => 'توزيع البنود الرئيسية',
        'other' => 'باقي البنود',
        'top_categories' => 'أعلى 5 بنود عبر آخر 6 شهور',
        'stack_hint' => 'كل عمود هو الشهر، وكل شريحة بند من بنوده.',
        'direct' => 'على البند نفسه',
        'categories_ranked' => 'ترتيب البنود حسب الإنفاق',
        'drill_in' => 'عرض البنود الفرعية',
        'level_total' => 'إجمالي هذا المستوى',
        'payments' => '{0} لا عمليات|{1} عملية واحدة|[2,*] :count عمليات',
        'heatmap' => 'خريطة الإنفاق اليومي',
        'accounts' => 'الصرف حسب الحساب',
        'cumulative' => 'النمو التراكمي خلال الشهر',
        'same_day' => 'في نفس اليوم من :month: :amount',
        'compare' => 'مقارنة البنود',
        'weekdays' => 'الإنفاق على أيام الأسبوع',
        'breakdown' => 'تفصيل البند وبنوده الفرعية',
    ],

    /*
    | The calendar heatmap, and the weekday totals read off the same grid.
    */
    'heatmap' => [
        'span' => 'آخر 12 شهراً، تنتهي في :date',
        'reading' => 'خريطة الإنفاق اليومي من :from إلى :to',
        'day' => ':weekday :date · :value',
        'quiet' => ':weekday :date · لا مصروف',
        'peak' => 'أعلى يوم إنفاق: :date · :value',
        'less' => 'أقل',
        'more' => 'أكثر',
    ],

    'sections' => [
        'figures' => 'مؤشرات سريعة',
        'smallest' => 'أقل 5 بنود',
        'kinds' => 'حسب نوع البند',
        'movers' => 'أكبر التغيّرات',
        'movers_up' => 'الأكثر زيادة',
        'movers_down' => 'الأكثر نقصاناً',
        'latest_expenses' => 'آخر المصروفات',
        'beneficiaries' => 'أعلى المستفيدين',
        'subscriptions' => 'الاشتراكات المتكرّرة',
        'subscriptions_yearly' => 'الإجمالي السنوي المتوقع',
    ],
    'movers' => [
        'moved' => 'من :previous إلى :current',
        'new' => 'جديد',
    ],

    /*
    | The last row of the dashboard: the ledger itself, who the money went
    | to, and what gets paid again next month.
    */
    'latest' => [
        'subtitle' => 'آخر :count مصروفات، أحدثها أولاً.',
        'all' => 'كل المصروفات',
    ],

    'beneficiaries' => [
        'last' => 'آخر عملية :date',
        'never' => 'لا عمليات',
    ],

    'subscriptions' => [
        'subtitle' => 'المتوسط الشهري عبر آخر :count شهور.',
        'monthly_total' => 'الإجمالي الشهري',
    ],

    'empty' => [
        'no_beneficiaries' => 'لا مستفيدين في هذه الفترة.',
        'no_data' => 'لا توجد مصروفات في هذه الفترة.',
        'no_movers' => 'لا توجد تغيّرات تُذكر مقارنة بالشهر الماضي.',
        'no_subscriptions' => 'لا توجد اشتراكات مسجّلة.',
    ],
];
