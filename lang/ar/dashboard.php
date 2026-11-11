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
        'custom' => 'مدة مخصصة',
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

    'mode' => [
        'label' => 'طريقة الحساب',
        'rollup' => 'مع البنود الفرعية',
        'own' => 'البند نفسه فقط',
    ],

    'kpi' => [
        'today' => 'مصروف اليوم',
        'month' => 'مصروف الشهر',
        'year' => 'مصروف السنة',
        'projection' => 'التوقع لنهاية الشهر',
        'vs_yesterday' => 'مقارنة بأمس',
        'vs_last_week' => 'مقارنة بالأسبوع الماضي',
        'vs_last_month' => 'مقارنة بالشهر الماضي',
        'vs_last_year' => 'مقارنة بالسنة الماضية',
        'projection_hint' => 'المتوسط اليومي × أيام الشهر.',
    ],

    'change' => [
        'up' => 'زيادة :percent%',
        'down' => 'نقصان :percent%',
        'flat' => 'بدون تغيير',
        'no_baseline' => 'لا توجد فترة سابقة للمقارنة',
    ],

    'metrics' => [
        'daily_average' => 'المتوسط اليومي',
        'monthly_average' => 'المتوسط الشهري',
        'average_transaction' => 'متوسط العملية',
        'operations' => 'عدد العمليات',
        'burn_rate' => 'معدل الحرق اليومي',
        'days_remaining' => 'أيام متبقية في الشهر',
        'remaining_budget' => 'المتاح من الحد الشهري العام',
        'peak_day' => 'أعلى يوم إنفاق',
        'all_time' => 'الإجمالي منذ البداية',
    ],

    'charts' => [
        'trend' => 'تطوّر الإنفاق',
        'trend_30_days' => 'آخر 30 يوماً',
        'trend_6_months' => 'آخر 6 شهور',
        'trend_12_months' => 'آخر 12 شهراً',
        'distribution' => 'توزيع البنود الرئيسية',
        'top_categories' => 'أعلى 5 بنود عبر آخر 6 شهور',
        'categories_ranked' => 'ترتيب البنود حسب الإنفاق',
        'heatmap' => 'خريطة الإنفاق اليومي',
        'payment_methods' => 'توزيع طرق الدفع',
        'weekdays' => 'الإنفاق على أيام الأسبوع',
        'cumulative' => 'النمو التراكمي خلال الشهر',
        'compare' => 'مقارنة البنود',
        'breakdown' => 'تفصيل البند وبنوده الفرعية',
    ],

    'sections' => [
        'movers' => 'أكبر التغيّرات',
        'movers_up' => 'الأكثر زيادة',
        'movers_down' => 'الأكثر نقصاناً',
        'latest_expenses' => 'آخر المصروفات',
        'beneficiaries' => 'أعلى المستفيدين',
        'subscriptions' => 'الاشتراكات المتكرّرة',
        'subscriptions_yearly' => 'الإجمالي السنوي المتوقع',
        'bottom_categories' => 'أقل 5 بنود',
    ],

    'empty' => [
        'no_data' => 'لا توجد مصروفات في هذه الفترة.',
        'no_movers' => 'لا توجد تغيّرات تُذكر مقارنة بالشهر الماضي.',
        'no_subscriptions' => 'لا توجد اشتراكات مسجّلة.',
    ],
];
