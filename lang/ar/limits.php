<?php

/*
| Limits. The 'warnings' group is the wording the product is judged on: a
| category over its maximum is reported, never blocked, so every line here
| is informative and none of it reads like a rejection.
*/

return [
    'title' => 'الحدود والتجاوزات',
    'subtitle' => 'البنود التي تجاوزت حدّها أو اقتربت منه أو لم تبلغ حدّها الأدنى.',

    'banner' => [
        'exceeded' => '{1} بند واحد تجاوز الحد الأقصى — إجمالي الزيادة :total|[2,*] :count بنود تجاوزت الحد الأقصى — إجمالي الزيادة :total',
        'near_max' => '{1} بند واحد اقترب من حدّه الأقصى|[2,*] :count بنود اقتربت من حدودها القصوى',
        'under_min' => '{1} بند واحد لم يبلغ حدّه الأدنى — الناقص :total|[2,*] :count بنود لم تبلغ حدّها الأدنى — إجمالي الناقص :total',
        'more' => '{1} وبند آخر.|[2,*] و:count بنود أخرى.',
    ],

    'actions' => [
        'details' => 'عرض التفاصيل',
    ],

    'bell' => [
        'exceeded' => '{1} بند واحد تجاوز الحد الأقصى — الزيادة :total|[2,*] :count بنود تجاوزت الحد الأقصى — إجمالي الزيادة :total',
        'clear' => 'لا يوجد بند متجاوز لحدّه.',
    ],

    'fields' => [
        'min' => 'الحد الأدنى',
        'max' => 'الحد الأقصى',
        'spent' => 'المصروف',
        'remaining' => 'المتاح',
        'over_amount' => 'الزيادة',
        'shortfall' => 'الناقص للحد الأدنى',
        'percent_used' => 'نسبة الاستهلاك',
        'period' => 'فترة الحد',
    ],

    'sections' => [
        'exceeded' => 'البنود المتجاوزة للحد الأقصى',
        'exceeded_empty' => 'لا يوجد بند متجاوز لحدّه الأقصى.',
        'near_max' => 'البنود القريبة من الحد',
        'near_max_empty' => 'لا يوجد بند قريب من حدّه الأقصى.',
        'under_min' => 'البنود تحت الحد الأدنى',
        'under_min_empty' => 'كل البنود بلغت حدّها الأدنى.',
    ],

    'no_limit' => 'بدون حد محدّد',
    'not_blocking' => 'التحذير للعلم فقط — المصروف مسجّل ومحفوظ.',

    'override' => [
        'title' => 'حدود استثنائية لفترة',
        'subtitle' => 'حد مختلف يسري على فترة محدّدة فقط — مثل زيادة حد الكهرباء في الصيف.',
        'add' => 'إضافة فترة استثنائية',
        'period_start' => 'بداية الفترة',
        'period_end' => 'نهاية الفترة',
        'reason' => 'السبب',
        'active_now' => 'سارية الآن',
        'empty' => 'لا توجد فترات استثنائية لهذا البند.',
        'created' => 'تمت إضافة الفترة الاستثنائية.',
        'deleted' => 'تم حذف الفترة الاستثنائية.',
    ],

    'errors' => [
        'overlapping_override' => 'توجد فترة حد استثنائي أخرى متداخلة مع هذه الفترة لنفس البند.',
        'backwards_period' => 'تاريخ نهاية الفترة لا يمكن أن يسبق تاريخ بدايتها.',
        'min_above_max' => 'الحد الأدنى لا يمكن أن يكون أكبر من الحد الأقصى.',
    ],

    'warnings' => [
        'exceeded' => 'تم تجاوز الحد الأقصى لبند «:name» — الحد: :max، المصروف: :spent، الزيادة: :over (:percent%).',
        'near_max' => 'بند «:name» اقترب من الحد الأقصى — المصروف: :spent من :max (:percent%).',
        'under_min' => 'بند «:name» أقل من الحد الأدنى — المصروف: :spent من :min.',
    ],

    'periods' => [
        'daily' => 'اليوم',
        'weekly' => 'هذا الأسبوع',
        'monthly' => 'هذا الشهر',
        'yearly' => 'هذه السنة',
    ],
];
