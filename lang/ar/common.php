<?php

/*
| Chrome shared by every screen: the shell, the sections, the verbs on the
| buttons and the short confirmations. Anything that belongs to one screen
| lives in that screen's own group instead.
*/

return [
    'app_name' => 'Xtreme CompanyCash',
    'company' => 'Xtreme',

    'email' => 'البريد الإلكتروني',
    'password' => 'كلمة المرور',
    'remember_me' => 'تذكّرني',

    'login' => 'تسجيل الدخول',
    'logout' => 'تسجيل الخروج',

    // Section names: each one is both the page title and its nav label.
    'dashboard' => 'لوحة التحكم',
    'dashboard_placeholder' => 'لوحة التحكم الكاملة بالإحصائيات والرسوم البيانية سيتم بناؤها في المرحلة P7.',
    'categories' => 'البنود',
    'expenses' => 'المصروفات',
    'limits' => 'الحدود',
    'reports' => 'التقارير',
    'settings' => 'الإعدادات',
    'trash' => 'سلة المهملات',

    'close' => 'إغلاق',
    'key_escape' => 'Esc',
    'dismiss' => 'إخفاء',
    'no_results' => 'مفيش نتائج مطابقة.',
    'command_palette' => 'لوحة الأوامر',
    'command_placeholder' => 'ابحث أو نفّذ أمراً…',

    'navigation' => 'التنقّل الرئيسي',
    'breadcrumbs' => 'مسار التنقّل',
    'pagination' => 'تصفّح الصفحات',
    'pagination_summary' => 'عرض :first–:last من :total',
    'previous' => 'السابق',
    'next' => 'التالي',

    'date_from' => 'من تاريخ',
    'date_to' => 'إلى تاريخ',

    /*
    | How a figure is written out. The unit that sits next to an amount,
    | and the short forms a card uses for a big number. Which side of the
    | amount the unit sits on is grammar, so it lives in App\Support\Format.
    */
    'currency' => [
        'EGP' => 'ج.م',
        'USD' => 'دولار',
        'EUR' => 'يورو',
        'SAR' => 'ر.س',
        'AED' => 'د.إ',
    ],

    'units' => [
        'thousand' => ':value ألف',
        'million' => ':value مليون',
        'billion' => ':value مليار',
    ],

    'theme' => 'المظهر',
    'theme_light' => 'نهاري',
    'theme_dark' => 'ليلي',
    'theme_system' => 'حسب النظام',

    'language' => 'اللغة',
    'language_ar' => 'العربية',
    'language_en' => 'English',

    'login_title' => 'تسجيل الدخول',
    'login_subtitle' => 'أدخل بياناتك للوصول إلى نظام مصروفات الشركة.',

    'actions' => [
        'add' => 'إضافة',
        'save' => 'حفظ',
        'save_and_new' => 'حفظ وإضافة آخر',
        'cancel' => 'إلغاء',
        'edit' => 'تعديل',
        'delete' => 'حذف',
        'restore' => 'استعادة',
        'confirm' => 'تأكيد',
        'apply' => 'تطبيق',
        'reset' => 'إعادة الضبط',
        'search' => 'بحث',
        'clear_filters' => 'إلغاء الفلاتر',
        'export' => 'تصدير',
        'import' => 'استيراد',
        'download' => 'تنزيل',
        'upload' => 'رفع ملف',
        'print' => 'طباعة',
        'copy' => 'نسخ',
        'back' => 'رجوع',
        'retry' => 'إعادة المحاولة',
        'undo' => 'تراجع',
        'details' => 'عرض التفاصيل',
        'more' => 'المزيد',
    ],

    'labels' => [
        'actions' => 'إجراءات',
        'status' => 'الحالة',
        'total' => 'الإجمالي',
        'count' => 'العدد',
        'percent' => 'النسبة',
        'created_at' => 'تاريخ الإنشاء',
        'updated_at' => 'تاريخ التعديل',
        'created_by' => 'أنشأه',
        'updated_by' => 'عدّله',
        'deleted_at' => 'تاريخ الحذف',
        'active' => 'مفعّل',
        'inactive' => 'موقوف',
        'all' => 'الكل',
        'none' => 'بدون',
        'optional' => 'اختياري',
        'required' => 'مطلوب',
        'yes' => 'نعم',
        'no' => 'لا',
    ],

    'messages' => [
        'created' => 'تمت الإضافة.',
        'updated' => 'تم حفظ التعديلات.',
        'deleted' => 'تم الحذف.',
        'restored' => 'تمت الاستعادة.',
        'confirm_delete' => 'تأكيد الحذف',
        'irreversible' => 'لا يمكن التراجع عن هذه الخطوة.',
        'loading' => 'جارٍ التحميل…',
        'saving' => 'جارٍ الحفظ…',
        'empty' => 'لا توجد بيانات بعد.',
        'error' => 'حدث خطأ غير متوقع. حاول مرة أخرى.',
    ],
];
