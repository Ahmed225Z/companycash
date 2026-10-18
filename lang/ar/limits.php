<?php

return [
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
