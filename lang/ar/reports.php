<?php

/*
| Reports: the types on offer, the filters that shape them, and the wording
| of the printed document. What an export or an import says for itself is
| in the exports and the imports group, not here.
*/

return [
    'title' => 'التقارير',
    'subtitle' => 'تقارير جاهزة للتصدير، تحترم الفلاتر واللغة المختارة.',

    'types' => [
        'expenses' => 'تقرير المصروفات',
        'categories' => 'تقرير البنود',
        'monthly' => 'التقرير الشهري',
        'yearly' => 'التقرير السنوي',
        'beneficiaries' => 'تقرير المستفيدين',
        'subscriptions' => 'تقرير الاشتراكات',
        'limits' => 'تقرير الحدود والتجاوزات',
    ],

    'filters' => [
        'period' => 'الفترة',
        // Kept, and deliberately unread: a report follows the period and the
        // grouping, and the screen offers no category filter (D-067).
        'category' => 'البند',
        'group_by' => 'التجميع حسب',
        'group_by_category' => 'البند',
        'group_by_department' => 'القسم',
        'group_by_month' => 'الشهر',
        'group_by_year' => 'السنة',
        'group_by_account' => 'الحساب',
        'group_by_beneficiary' => 'المستفيد',
    ],

    /*
    | عناوين أعمدة لا تملكها شاشة أخرى. ما تملكه شاشة أخرى يُقرأ من
    | مجموعتها — الإجمالي والنسبة وعدد العمليات — وهنا ما يضيفه التقرير.
    */
    'columns' => [
        'last_payment' => 'آخر عملية',
    ],

    'totals' => [
        'rows' => '{1} صف واحد|[2,*] :count صفوف',
    ],

    'generated_at' => 'تاريخ إنشاء التقرير: :date',
    'period_line' => 'الفترة: من :from إلى :to',
    'no_data' => 'لا توجد بيانات في هذه الفترة لإنشاء التقرير.',

    /*
    | المستند المطبوع نفسه (P8.2). ما تقوله الشاشات يُقرأ من مجموعاتها —
    | الحدود والتصدير واللوحة — وهنا ما لا يقوله غير ورقة مطبوعة: ترويستها
    | وملخّصها وتذييل صفحاتها. واسم نوع التقرير وسطر تاريخ الإنشاء ورسالة
    | «لا توجد بيانات» فوق: موجودة من قبله ويستعملها كما هي.
    */
    'document' => [
        'menu' => 'تقرير PDF',

        'summary' => [
            'operations' => ':count عملية',
            'against' => 'مقارنة بالفترة السابقة',
            'daily_average' => 'المتوسط اليومي',
            'per_operation' => 'متوسط العملية',
        ],

        'sections' => [
            'chart' => 'شكل الإنفاق',
            'exceeded' => 'البنود المتجاوزة',
            'categories' => 'تفصيل البنود',
        ],

        'peak' => 'أعلى عمود: :value',
        'overspend' => ':count بند تجاوز حدّه بإجمالي :total فوق الحد.',
        'page' => 'صفحة :page من :total',
    ],
];
