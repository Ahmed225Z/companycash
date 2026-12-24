<?php

/*
| Chrome shared by every screen: the shell, the sections, the verbs on the
| buttons and the short confirmations. Anything that belongs to one screen
| lives in that screen's own group instead.
*/

return [
    'app_name' => 'Xtreme CompanyCash',
    'company' => 'Xtreme',

    'email' => 'Email address',
    'password' => 'Password',
    'remember_me' => 'Remember me',

    'login' => 'Sign in',
    'logout' => 'Sign out',

    // Section names: each one is both the page title and its nav label.
    'dashboard' => 'Dashboard',
    'categories' => 'Categories',
    'income' => 'Income',
    'expenses' => 'Expenses',
    'clients' => 'Clients',
    'base_data' => 'Base data',
    'employees' => 'Employees',
    'limits' => 'Limits',
    'reports' => 'Reports',
    'periods' => 'Month closing',
    'import_export' => 'Import and export',
    'users' => 'Accounts',
    'audit' => 'Change log',
    'settings' => 'Settings',
    'trash' => 'Trash',
    'account' => 'My account',

    /*
    | What the command palette matches on besides the label itself: the
    | other word somebody might type, including the one in the other
    | language. Nobody reads these; they are there to be searched.
    */
    'keywords' => [
        'dashboard' => 'dashboard home overview الرئيسية لوحة',
        'income' => 'income revenue collections الدخل التحصيل',
        'expenses' => 'expenses spending invoices المصروفات الصرف',
        'clients' => 'clients customers العملاء عميل',
        'base_data' => 'base data services cost types sources currencies rates البيانات الأساسية الخدمات العملات',
        'employees' => 'employees staff team payroll salary commission الموظفين الفريق المرتبات العمولة',
        'categories' => 'categories tree sections البنود الشجرة',
        'limits' => 'limits budget ceiling الحدود الميزانية',
        'reports' => 'reports التقارير',
        'periods' => 'periods months lock close قفل الشهر الشهور',
        'data' => 'import export excel csv backup استيراد تصدير',
        'settings' => 'settings preferences الإعدادات',
        'trash' => 'trash deleted restore المحذوفات السلة',
        'users' => 'users accounts roles permissions المستخدمين الصلاحيات الأدوار',
        'audit' => 'audit log trail history changes السجل التعديلات المراجعة',
        'account' => 'account profile password language حسابي كلمة المرور',
    ],

    'navigation_group' => 'Go to',
    'toggle_sidebar' => 'Show or hide the sidebar',
    'collapse_sidebar' => 'Collapse the sidebar',
    'search_everything' => 'Search…',
    'key_command' => '⌘K',
    'soon' => 'Soon',

    'close' => 'Close',
    'key_escape' => 'Esc',
    'dismiss' => 'Dismiss',
    'no_results' => 'Nothing matches that.',
    'command_palette' => 'Command palette',
    'command_placeholder' => 'Search or run a command…',

    'navigation' => 'Main navigation',
    'breadcrumbs' => 'Breadcrumbs',
    'pagination' => 'Pagination',
    'pagination_summary' => 'Showing :first–:last of :total',
    'previous' => 'Previous',
    'next' => 'Next',

    'date_from' => 'From',
    'date_to' => 'To',

    /*
    | How a figure is written out. The unit that sits next to an amount,
    | and the short forms a card uses for a big number. Which side of the
    | amount the unit sits on is grammar, so it lives in App\Support\Format.
    */
    'currency' => [
        'EGP' => 'EGP',
        'USD' => 'USD',
        'EUR' => 'EUR',
        'SAR' => 'SAR',
        'AED' => 'AED',
    ],

    'units' => [
        'thousand' => ':valueK',
        'million' => ':valueM',
        'billion' => ':valueB',
    ],

    'theme' => 'Appearance',
    'theme_light' => 'Light',
    'theme_dark' => 'Dark',
    'theme_system' => 'System',

    'language' => 'Language',
    'language_ar' => 'العربية',
    'language_en' => 'English',

    'login_title' => 'Sign in',
    'login_subtitle' => 'Enter your credentials to reach the company expense system.',

    'actions' => [
        'save' => 'Save',
        'save_and_new' => 'Save and add another',
        'cancel' => 'Cancel',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'restore' => 'Restore',
        'reset' => 'Reset',
        'search' => 'Search',
        'clear_filters' => 'Clear filters',
        'export' => 'Export',
        'download' => 'Download',
        'undo' => 'Undo',
    ],

    'labels' => [
        'actions' => 'Actions',
        'status' => 'Status',
        'total' => 'Total',
        'count' => 'Count',
        'percent' => 'Share',
        'created_at' => 'Created',
        'updated_at' => 'Updated',
        'created_by' => 'Created by',
        'updated_by' => 'Updated by',
        'deleted_at' => 'Deleted',
        'active' => 'Active',
        'inactive' => 'Inactive',
        'all' => 'All',
        'none' => 'None',
        'optional' => 'Optional',
        'required' => 'Required',
        'yes' => 'Yes',
        'no' => 'No',
    ],

    'messages' => [
        'confirm_delete' => 'Confirm deletion',
        'irreversible' => 'This step cannot be undone.',
    ],
];
