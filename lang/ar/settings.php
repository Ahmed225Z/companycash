<?php

/*
| Settings. The field keys match App\Support\Settings::DEFAULTS one for one,
| and the group keys match its GROUPS, so the screen can be driven straight
| off those constants instead of a second list kept in step by hand.
*/

return [
    'title' => 'الإعدادات',
    'subtitle' => 'إعدادات النظام العامة واللغة والسياسات المالية.',

    'groups' => [
        'general' => 'عام',
        'localisation' => 'اللغة والعرض',
        'finance' => 'الإعدادات المالية',
        'tax' => 'الضرائب والمضاعفات',
        'policy' => 'سياسات الاعتماد والتوزيع',
        'alerts' => 'حدود التنبيهات',
    ],

    'fields' => [
        'company_name' => 'اسم الشركة',
        'company_logo' => 'شعار الشركة',
        'default_currency' => 'العملة الافتراضية',
        'default_locale' => 'اللغة الافتراضية',
        'default_theme' => 'المظهر الافتراضي',
        'numerals' => 'شكل الأرقام',
        'show_hijri' => 'إظهار التاريخ الهجري',
        'fiscal_year_start_month' => 'شهر بداية السنة المالية',
        'global_monthly_max' => 'الحد الشهري العام',
        'warn_threshold_percent' => 'نسبة التحذير من الحد',
        'vat_on_ad_spend_percent' => 'ضريبة القيمة المضافة على إنفاق الإعلانات',
        'extra_discount_percent' => 'نسبة الخصم الإضافية',
        'approval_required_above' => 'حد اعتماد الدخل',
        'expense_approval_required_above' => 'حد اعتماد المصروف',
        'shared_allocation_method' => 'توزيع المصروفات المشتركة',
        'alert_payroll_share_max' => 'حد المرتبات من الدخل',
        'alert_sales_share_max' => 'حد السيلز والتسويق من الدخل',
        'alert_shared_share_max' => 'حد المصروفات المشتركة من الدخل',
        'alert_top_client_share_max' => 'حد تركّز أكبر عميل',
        'alert_recurring_share_min' => 'أقل نسبة للدخل المتكرر',
        'alert_overdue_days' => 'أيام تأخّر المديونية',
        'alert_loss_months' => 'شهور الخسارة المتتابعة',
    ],

    'hints' => [
        'company_logo' => 'يظهر في تقارير PDF وفي ترويسة النظام.',
        'default_locale' => 'اللغة التي يفتح بها النظام للمستخدم الجديد، ولكل مستخدم أن يغيّرها لنفسه.',
        'default_theme' => 'يمكن للمستخدم تجاوزه من مبدّل المظهر.',
        'numerals' => 'الأرقام اللاتينية هي الافتراضي، والعربية خيار للعرض فقط ولا تؤثر على الحساب.',
        'show_hijri' => 'يُعرض التاريخ الهجري بجانب الميلادي، لا بدلاً منه.',
        'global_monthly_max' => 'اتركه فارغاً لو مفيش حد عام على مصروفات الشركة كلها.',
        'warn_threshold_percent' => 'عند بلوغ هذه النسبة من الحد الأقصى يظهر تحذير «اقتربت من الحد».',
        'fiscal_year_start_month' => 'يُستخدم في التقارير السنوية.',
        // صيغ الملف وحجمه: مقروءان من الكود، فالأسماء والرقم لا يُكتبان هنا.
        'logo_file' => ':formats — بحد أقصى :size ميجابايت.',
        'vat_on_ad_spend_percent' => 'تُضاف على إنفاق الإعلانات قبل الخصم الإضافي (§6-أ).',
        'extra_discount_percent' => 'تُضاف بعد القيمة المضافة في معادلة تكلفة الإعلانات.',
        'approval_required_above' => 'أي حركة دخل فوق هذا المبلغ (بالجنيه، والافتراضي في المواصفات 10,000) تنتظر الاعتماد قبل أن تدخل التقارير. اتركه فارغاً فتدخل كل الحركات على طول.',
        'expense_approval_required_above' => 'أي مصروف فوق هذا المبلغ ينتظر الاعتماد قبل أن يدخل التقارير والحدود، ومستقل عن حد الدخل. اتركه فارغاً فتدخل كل المصروفات على طول.',
        'shared_allocation_method' => 'كيف تُوزَّع مصروفات القسم المشترك على الأقسام في تقرير ربحية الأقسام.',
        'alert_payroll_share_max' => 'ينبّه لو تجاوزت مرتبات الشهر هذه النسبة من صافي الدخل.',
        'alert_sales_share_max' => 'مرتبات السيلز زائد تسويق الشركة، كنسبة من الدخل.',
        'alert_shared_share_max' => 'المصروفات المشتركة كنسبة من الدخل.',
        'alert_top_client_share_max' => 'ينبّه لو زاد نصيب أكبر عميل من الدخل عن هذه النسبة.',
        'alert_recurring_share_min' => 'ينبّه لو نزل الدخل المتكرر (الباقات والاستضافة والصيانة) عن هذه النسبة من الإجمالي.',
        'alert_overdue_days' => 'ينبّه على المستحقات المتأخرة أكثر من هذا العدد من الأيام.',
        'alert_loss_months' => 'ينبّه لو كان صافي الربح سالباً هذا العدد من الشهور وراء بعضها.',
    ],

    'options' => [
        'share_none' => 'ما تتوزّعش (تفضل في المشترك)',
        'share_equal' => 'بالتساوي على الأقسام',
        'share_revenue' => 'بنسبة إيراد كل قسم',
        'share_headcount' => 'بنسبة عدد الموظفين',
        'numerals_latin' => 'لاتينية (0123)',
        'numerals_arabic' => 'عربية (٠١٢٣)',
        'locale_ar' => 'العربية',
        'locale_en' => 'English',
    ],

    'messages' => [
        'saved' => 'تم حفظ الإعدادات.',
        'logo_uploaded' => 'تم تحديث شعار الشركة.',
        'logo_removed' => 'تم حذف شعار الشركة.',
        'reset' => 'تمت إعادة الإعداد إلى قيمته الافتراضية.',
        'no_global_max' => 'لا يوجد حد شهري عام محدّد.',
        'no_approval' => 'مفيش اعتماد',
        'dated_saved' => 'تم تسجيل «:name» من :date.',
        'dated_removed' => 'تم حذف سطر من تاريخ «:name».',
    ],

    /*
    | النِسَب والحدود اللي ليها تاريخ سريان (المبدأ ٧ في §2). القيمة بتتغيّر
    | من يوم، واللي قبله يفضل زي ما هو — فالكارت بيعرض السطور نفسها مش
    | القيمة بس.
    */
    'dated' => [
        'subtitle' => 'كل قيمة من هنا بتسري من يوم معيّن، والحسابات القديمة ما تتغيّرش.',
        'value' => 'القيمة',
        'effective_from' => 'تسري من',
        'since' => 'من :date',
        'from' => 'من :date',
        'default' => 'القيمة الافتراضية',
        'confirm_remove' => 'حذف سطر «:name» بتاريخ :date؟',

        'actions' => [
            'change' => 'تغيير',
        ],

        'form' => [
            'title' => 'تغيير إعداد',
            'subtitle' => 'القيمة الجديدة واليوم اللي تبدأ منه. تسجيل نفس اليوم مرة تانية تصحيح له.',
        ],

        'hints' => [
            'money' => 'اتركه فارغاً فمفيش اعتماد مطلوب.',
            'effective_from' => 'اليوم اللي القيمة الجديدة تبدأ منه — الحركات قبله بتفضل بالقيمة القديمة.',
        ],
    ],

    'rates' => [
        'tax_on_revenue_rate' => 'ضريبة الإيراد',
        'commission_rate' => 'نسبة العمولة',
    ],

    'errors' => [
        'unknown_key' => 'مفيش إعداد بالاسم «:key».',
        'not_dated' => '«:name» إعداد بقيمة واحدة، مالوش تاريخ سريان.',
    ],

];
