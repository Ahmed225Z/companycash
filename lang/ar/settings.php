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
    ],

    'options' => [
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
    ],

    'account' => [
        'title' => 'حسابي',
        // مكتوب ومتروك بلا قارئ عن عمد: المظهر إعداد نظام، مش تفضيل لكل
        // حساب (D-068).
        'theme' => 'المظهر المفضّل',
        'language' => 'اللغة المفضّلة',
    ],
];
