<?php

/*
| The categories screen: the tree, its form, and the questions asked before
| a category is deleted. The 'errors' group is raised by the domain layer
| (TreeException); what a deleted category reads once it is in the trash
| is in the trash's own group.
*/

return [
    'title' => 'بنود المصروفات',
    'subtitle' => 'شجرة البنود وبنودها الفرعية، وحدود كل بند.',

    'fields' => [
        'name_ar' => 'الاسم بالعربية',
        'name_en' => 'الاسم بالإنجليزية',
        'code' => 'الكود المحاسبي',
        'description' => 'الوصف',
        'icon' => 'الأيقونة',
        'color' => 'اللون',
        'type' => 'النوع',
        'parent' => 'البند الأب',
        'min_limit' => 'الحد الأدنى',
        'max_limit' => 'الحد الأقصى',
        'limit_period' => 'فترة الحد',
        'limit_includes_children' => 'احتساب البنود الفرعية مع البند',
        'is_active' => 'بند مفعّل',
    ],

    'hints' => [
        'name_en' => 'اختياري — لو سبته فاضي هياخد الاسم العربي.',
        'code' => 'اختياري — للربط مع الدليل المحاسبي.',
        'color' => 'يُستخدم لتمييز البند في الرسوم البيانية.',
        'limits' => 'تجاوز الحد الأقصى يظهر كتحذير فقط ولا يمنع تسجيل المصروف.',
        'limit_includes_children' => 'لو مفعّل، يُحسب الحد على إجمالي البند وكل بنوده الفرعية.',
        'parent' => 'اتركه بدون قيمة ليكون البند رئيسياً.',
        'is_active' => 'البند الموقوف لا يظهر في قوائم إضافة المصروفات، ومصروفاته القديمة تبقى محفوظة.',
    ],

    'columns' => [
        'name' => 'البند',
        'type' => 'النوع',
        'total' => 'الإجمالي',
        'limit' => 'استهلاك الحد',
        'status' => 'الحالة',
        'count' => 'المصروفات',
    ],

    'filters' => [
        'search' => 'ابحث باسم البند أو كوده…',
        'period' => 'الفترة',
        'type' => 'كل الأنواع',
        'status' => 'كل الحالات',
        'status_label' => 'حالة الحد',
        'activity' => 'الكل',
        'activity_label' => 'التفعيل',
        'view' => 'طريقة احتساب الإجمالي',
    ],

    'actions' => [
        'add' => 'إضافة بند',
        'add_child' => 'إضافة بند فرعي',
        'edit' => 'تعديل البند',
        'move' => 'نقل البند',
        'reorder' => 'إعادة الترتيب',
        'move_up' => 'تحريك لأعلى',
        'move_down' => 'تحريك لأسفل',
        'expand_all' => 'فتح الشجرة',
        'collapse_all' => 'طي الشجرة',
    ],

    'form' => [
        'create' => 'بند جديد',
        'create_child' => 'بند فرعي تحت «:parent»',
        'edit' => 'تعديل «:name»',
        'subtitle' => 'الاسم والنوع ومكانه في الشجرة، وحدوده.',
        'basics' => 'البيانات الأساسية',
        'presentation' => 'العرض',
        'limits' => 'الحدود',
    ],

    'tree' => [
        'root' => 'بند رئيسي',
        'level' => 'المستوى :depth',
        'children_count' => '{0} لا توجد بنود فرعية|{1} بند فرعي واحد|[2,*] :count بنود فرعية',
        'rollup' => 'تراكمي',
        'own' => 'مباشر',
        'no_limit' => 'بدون حد',
        'limit_usage' => ':spent من :max — حد :period',
        'expand' => 'فتح «:name»',
        'collapse' => 'طي «:name»',
        'reading_rollup' => ':period — كل رقم هنا يشمل البند وكل ما تحته.',
        'reading_own' => ':period — كل رقم هنا للبند نفسه، من غير بنوده الفرعية.',
        'own_total' => 'إنفاق البند نفسه',
        'rollup_total' => 'الإجمالي مع البنود الفرعية',
        'reordered' => 'تم حفظ الترتيب الجديد.',
        'moved_within' => 'اتغيّر ترتيب «:name» في مستواه.',
        'moved_under' => 'اتنقل «:name» تحت «:parent».',
        'moved_to_root' => 'بقى «:name» بندًا رئيسيًا.',
    ],

    'deletion' => [
        'promote_children' => 'نقل البنود الفرعية إلى الأب الأعلى',
        'delete_branch' => 'حذف البند وكل بنوده الفرعية',
        'plain' => 'هيتحذف البند «:name».',
        'question' => 'البند «:name» له بنود فرعية. اختر طريقة الحذف:',
        'strategy' => 'طريقة الحذف',
        'with_expenses' => '{1} للبند مصروف واحد مرتبط به، وسيُحذف معه حذفاً قابلاً للاستعادة.|[2,*] للبند :count مصروفات مرتبطة به، وستُحذف معه حذفاً قابلاً للاستعادة.',
        'recoverable' => 'الحذف قابل للاستعادة من سلة المهملات.',
    ],

    'empty' => [
        'title' => 'لا توجد بنود بعد',
        'body' => 'ابدأ بإضافة أول بند مصروفات — مثل الكهرباء أو الإيجار أو السلف.',
        'no_matches' => 'مفيش بند مطابق للبحث أو الفلاتر المختارة.',
    ],

    'messages' => [
        'created' => 'تمت إضافة البند «:name».',
        'updated' => 'تم حفظ تعديلات البند «:name».',
        'move_undone' => 'تم التراجع عن النقل.',
        'deleted' => 'تم حذف البند «:name».',
    ],

    'errors' => [
        'self_parent' => 'لا يمكن جعل البند «:name» أبًا لنفسه.',
        'cycle' => 'لا يمكن نقل البند «:name» إلى داخل «:parent» لأنه أحد بنوده الفرعية.',
        'too_deep' => 'شجرة البنود لا تسمح بأكثر من :max مستويات.',
        'subtree_too_deep' => 'نقل «:name» إلى هنا سيتجاوز الحد المسموح به وهو :max مستويات، لأن له بنودًا فرعية.',
        'foreign_sibling' => 'لا يمكن إعادة ترتيب بنود تتبع آباء مختلفين في عملية واحدة.',
    ],
];
