<?php

/*
| The expenses screen: the table, its filters, the form and the quick-add
| row. The 'errors' group is raised by the domain layer (ExpenseException).
*/

return [
    'title' => 'المصروفات',
    'subtitle' => 'كل المصروفات المسجّلة، مرتّبة بتاريخ الصرف.',
    'item' => 'مصروف',

    'fields' => [
        'category' => 'البند',
        'title' => 'البيان',
        'amount' => 'القيمة',
        'currency' => 'العملة',
        'spent_at' => 'تاريخ الصرف',
        'payment_method' => 'طريقة الدفع',
        'reference' => 'المرجع',
        'beneficiary' => 'المستفيد',
        'notes' => 'الملاحظات',
        'attachment' => 'المرفق',
    ],

    'hints' => [
        'title' => 'اختياري — وصف قصير يميّز المصروف في الجدول.',
        'beneficiary' => 'اسم الشخص أو الجهة التي صُرف لها المبلغ — مهم في بند السلف.',
        'reference' => 'رقم الفاتورة أو الإيصال أو التحويل.',
        'spent_at' => 'تاريخ صرف المبلغ فعلياً، وهو التاريخ الذي تُبنى عليه كل الإحصائيات.',
    ],

    'actions' => [
        'add' => 'إضافة مصروف',
        'quick_add' => 'إضافة سريعة',
        'edit' => 'تعديل المصروف',
        'duplicate' => 'تكرار المصروف',
    ],

    'filters' => [
        'title' => 'الفلاتر',
        'search' => 'ابحث في البيان أو المرجع أو المستفيد…',
        'category' => 'البند',
        'include_children' => 'مع البنود الفرعية',
        'payment_method' => 'طريقة الدفع',
        'type' => 'نوع البند',
        'beneficiary' => 'المستفيد',
        'amount_from' => 'القيمة من',
        'amount_to' => 'القيمة إلى',
        'summary' => '{1} مصروف واحد مطابق|[2,*] :count مصروف مطابق',
    ],

    'empty' => [
        'title' => 'لا توجد مصروفات',
        'body' => 'سجّل أول مصروف، أو خفّف الفلاتر لو كنت تبحث عن مصروف قديم.',
    ],

    'messages' => [
        'created' => 'تم تسجيل المصروف.',
        'updated' => 'تم حفظ تعديلات المصروف.',
        'deleted' => 'تم حذف المصروف.',
        'restored' => 'تمت استعادة المصروف.',
        'confirm_delete' => 'سيُحذف المصروف حذفاً قابلاً للاستعادة من سلة المهملات.',
    ],

    'trash' => [
        'title' => 'المصروفات المحذوفة',
        'empty' => 'لا توجد مصروفات محذوفة.',
    ],

    'errors' => [
        'non_positive_amount' => 'قيمة المصروف يجب أن تكون أكبر من صفر.',
        'missing_category' => 'يجب اختيار بند للمصروف.',
    ],
];
