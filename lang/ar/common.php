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

    'login' => 'تسجيل الدخول',
    'logout' => 'تسجيل الخروج',

    // Section names: each one is both the page title and its nav label.
    'dashboard' => 'لوحة التحكم',
    'categories' => 'البنود',
    'income' => 'الدخل',
    'expenses' => 'المصروفات',
    'clients' => 'العملاء',
    'base_data' => 'البيانات الأساسية',
    'employees' => 'الموظفون',
    'capital' => 'رأس المال والأصول',
    'receivables' => 'مستحقات العملاء',
    'indicators' => 'المؤشرات الشهرية',
    'my_sales' => 'مبيعاتي',
    'payroll' => 'المرتبات والسلف',
    'recurring' => 'المتكررات',
    'limits' => 'الحدود',
    'reports' => 'التقارير',
    'approvals' => 'الاعتماد',
    'periods' => 'قفل الشهور',
    'import_export' => 'استيراد وتصدير',
    'users' => 'المستخدمون',
    'audit' => 'سجل التعديلات',
    'settings' => 'الإعدادات',
    'trash' => 'سلة المهملات',
    'account' => 'حسابي',

    /*
    | What the command palette matches on besides the label itself: the
    | other word somebody might type, including the one in the other
    | language. Nobody reads these; they are there to be searched.
    */
    'keywords' => [
        'dashboard' => 'dashboard home الرئيسية الإحصائيات',
        'income' => 'income revenue collections الدخل التحصيل الإيرادات',
        'expenses' => 'expenses spending المصروفات الصرف فواتير',
        'clients' => 'clients customers العملاء عميل الشركات',
        'base_data' => 'base data services currencies rates البيانات الأساسية الخدمات العملات أسعار الصرف',
        'employees' => 'employees staff payroll salary commission الموظفين الموظفون المرتبات العمولة',
        'capital' => 'capital assets owners partners رأس المال الأصول الشركاء إيداع سحب',
        'receivables' => 'receivables debts owed collect المستحقات الديون التحصيل المتأخرات',
        'indicators' => 'indicators kpi alerts المؤشرات التنبيهات',
        'my_sales' => 'sales commission mine مبيعاتي عمولتي',
        'payroll' => 'payroll salaries advances commission المرتبات السلف العمولات كشف',
        'recurring' => 'recurring subscriptions rent المتكررات الاشتراكات الإيجار الباقات',
        'categories' => 'categories tree البنود الشجرة الأقسام',
        'limits' => 'limits budget الحدود الميزانية التجاوز',
        'reports' => 'reports التقارير تقرير',
        'approvals' => 'approvals approve waiting اعتماد مراجعة بانتظار الموافقة',
        'periods' => 'periods months lock close قفل الشهر الشهور فتح مراجعة',
        'data' => 'import export excel csv استيراد تصدير نسخة احتياطية',
        'settings' => 'settings الإعدادات الضبط',
        'trash' => 'trash deleted restore المحذوفات السلة استعادة',
        'users' => 'users accounts roles permissions المستخدمين الصلاحيات الأدوار',
        'audit' => 'audit log trail history السجل التعديلات المراجعة من غيّر',
        'account' => 'account profile password language حسابي كلمة المرور اللغة',
    ],

    'navigation_group' => 'تنقّل',
    'toggle_sidebar' => 'إظهار أو إخفاء القائمة الجانبية',
    'collapse_sidebar' => 'طيّ القائمة',
    'search_everything' => 'ابحث…',
    'key_command' => '⌘K',
    'soon' => 'قريباً',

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
        'save' => 'حفظ',
        'save_and_new' => 'حفظ وإضافة آخر',
        'cancel' => 'إلغاء',
        'edit' => 'تعديل',
        'delete' => 'حذف',
        'restore' => 'استعادة',
        'reset' => 'إعادة الضبط',
        'search' => 'بحث',
        'clear_filters' => 'إلغاء الفلاتر',
        'export' => 'تصدير',
        'download' => 'تنزيل',
        'undo' => 'تراجع',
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
        'confirm_delete' => 'تأكيد الحذف',
        'irreversible' => 'لا يمكن التراجع عن هذه الخطوة.',
    ],
];
