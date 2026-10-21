<?php

/*
| Reports, plus the export and import wording they share. The import step
| names follow the order the flow actually takes: upload, map the columns,
| preview, then confirm — nothing is written before the preview.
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
        'category' => 'البند',
        'group_by' => 'التجميع حسب',
        'group_by_category' => 'البند',
        'group_by_month' => 'الشهر',
        'group_by_payment_method' => 'طريقة الدفع',
        'group_by_beneficiary' => 'المستفيد',
    ],

    'totals' => [
        'grand_total' => 'الإجمالي العام',
        'subtotal' => 'إجمالي فرعي',
        'rows' => '{1} صف واحد|[2,*] :count صفوف',
    ],

    'generated_at' => 'تاريخ إنشاء التقرير: :date',
    'period_line' => 'الفترة: من :from إلى :to',
    'no_data' => 'لا توجد بيانات في هذه الفترة لإنشاء التقرير.',

    'export' => [
        'title' => 'تصدير',
        'subtitle' => 'التصدير يشمل البيانات المعروضة بعد الفلاتر الحالية.',
        'excel' => 'Excel (.xlsx)',
        'csv' => 'CSV',
        'pdf' => 'PDF',
        'json' => 'نسخة احتياطية (JSON)',
        'json_hint' => 'نسخة كاملة: البنود والمصروفات والحدود والإعدادات.',
        'queued' => 'الملف كبير، وجاري تجهيزه في الخلفية — سنبلغك عند جهوزه.',
        'ready' => 'الملف جاهز للتنزيل.',
        'template' => 'تنزيل قالب فارغ',
    ],

    'import' => [
        'title' => 'استيراد',
        'subtitle' => 'يقبل Excel و CSV و JSON، ولا يُكتب أي صف قبل أن تراجع المعاينة.',

        'steps' => [
            'upload' => 'رفع الملف',
            'mapping' => 'مطابقة الأعمدة',
            'preview' => 'المعاينة',
            'confirm' => 'التأكيد',
        ],

        'file' => 'الملف',
        'file_hint' => 'الصيغ المقبولة: xlsx و csv و json.',
        'target' => 'نوع البيانات',

        'mapping' => [
            'title' => 'مطابقة أعمدة الملف بحقول النظام',
            'column' => 'عمود الملف',
            'field' => 'حقل النظام',
            'ignore' => 'تجاهل هذا العمود',
            'unmapped' => 'حقول مطلوبة لم تُطابق بعد: :fields',
        ],

        'preview' => [
            'title' => 'معاينة أول :count صف',
            'valid' => '{1} صف واحد سليم|[2,*] :count صفوف سليمة',
            'invalid' => '{0} لا توجد أخطاء|{1} صف واحد به خطأ|[2,*] :count صفوف بها أخطاء',
            'nothing_written' => 'لم يُكتب أي شيء في قاعدة البيانات بعد.',
        ],

        'options' => [
            'create_missing' => 'إنشاء البنود الناقصة تلقائياً',
            'create_missing_hint' => 'يمكن كتابة البند الفرعي بالشكل «السلف > أحمد أشرف».',
            'all_or_nothing' => 'إلغاء الاستيراد بالكامل لو فشل أي صف',
        ],

        'result' => [
            'title' => 'نتيجة الاستيراد',
            'succeeded' => '{1} نجح صف واحد|[2,*] نجح :count صف',
            'failed' => '{0} لم يفشل أي صف|{1} فشل صف واحد|[2,*] فشل :count صف',
            'download_errors' => 'تنزيل ملف الأخطاء',
            'rolled_back' => 'تم إلغاء الاستيراد بالكامل ولم تتغيّر أي بيانات.',
        ],

        'statuses' => [
            'pending' => 'في الانتظار',
            'previewed' => 'تمت المعاينة',
            'imported' => 'تم الاستيراد',
            'failed' => 'فشل',
        ],

        'batches' => [
            'title' => 'سجل عمليات الاستيراد',
            'file_name' => 'الملف',
            'type' => 'النوع',
            'status' => 'الحالة',
            'empty' => 'لا توجد عمليات استيراد سابقة.',
        ],

        'errors' => [
            'row' => 'الصف :row: :reason',
            'unreadable_file' => 'لا يمكن قراءة الملف — تأكد من الصيغة وأعد الرفع.',
            'empty_file' => 'الملف لا يحتوي على أي صفوف.',
            'unknown_category' => 'البند «:name» غير موجود، وخيار إنشاء البنود الناقصة موقوف.',
        ],
    ],
];
