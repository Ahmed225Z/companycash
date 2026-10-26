<?php

/*
| The expenses screen: the table, its filters, the form and the quick-add
| row. The 'errors' group is raised by the domain layer (ExpenseException).
*/

return [
    'title' => 'Expenses',
    'subtitle' => 'Every recorded expense, newest date spent first.',
    'item' => 'Expense',

    'columns' => [
        'date' => 'Date',
        'category' => 'Category',
        'description' => 'Description',
        'beneficiary' => 'Beneficiary',
        'payment_method' => 'Payment method',
        'amount' => 'Amount',
    ],

    /*
    | The table itself: the totals row under it, the row-count choice, and
    | the line that says the total belongs to the whole filtered result
    | rather than to the page on screen.
    */
    'table' => [
        'per_page' => 'Rows',
        'matching' => 'Total of :count matching expenses',
        'footnote' => 'The total covers every expense matching the filters, not only the rows on this page.',
    ],

    'fields' => [
        'category' => 'Category',
        'title' => 'Description',
        'amount' => 'Amount',
        'currency' => 'Currency',
        'spent_at' => 'Date spent',
        'payment_method' => 'Payment method',
        'reference' => 'Reference',
        'beneficiary' => 'Beneficiary',
        'notes' => 'Notes',
        'attachment' => 'Attachment',
    ],

    'hints' => [
        'title' => 'Optional — a short line to tell this expense apart in the table.',
        'beneficiary' => 'Who the money went to — this is what the advances ranking reports on.',
        'reference' => 'Invoice, receipt or transfer number.',
        'spent_at' => 'The day the money actually left; every statistic is grouped by it.',
    ],

    /*
    | The form itself: a drawer holding every field on an expense, and a
    | category picker searched by name, by code or by the path above it.
    */
    'form' => [
        'create' => 'Record an expense',
        'edit' => 'Edit expense',
        'subtitle' => 'The category, the amount and the date are required — the rest is what makes the reports say something.',
        'sections' => [
            'expense' => 'The expense',
            'details' => 'How it was paid',
            'attachment' => 'Attachment',
        ],
        'saved_and_new' => 'The expense has been recorded — the form is ready for the next one.',
    ],

    'picker' => [
        'label' => 'Category',
        'search' => 'Search categories by name or code…',
        'none' => 'No category chosen yet.',
        'empty' => 'No category matches this search.',
        'change' => 'Change category',
        'inactive' => 'Stopped',
        'more' => 'And :count more — narrow the search to see them.',
    ],

    /*
    | Quick add: one row inside the table (and a card on the dashboard)
    | with three fields only — category, amount and date — everything else
    | filled in later by editing.
    */
    'quick' => [
        'title' => 'Quick add',
        'hint' => 'Category, amount and date. The rest can be filled in by editing.',
        'category' => 'Pick a category',
        'submit' => 'Add',
        'full_form' => 'All fields',
        'done' => 'Added.',
    ],

    'attachment' => [
        'hint' => 'An image or a PDF, :size MB at most.',
        'current' => 'Current attachment',
        'open' => 'Open attachment',
        'remove' => 'Remove attachment',
        'missing' => 'The attached file is no longer on the server.',
        'uploading' => 'Uploading…',
    ],

    'actions' => [
        'add' => 'Add expense',
        'quick_add' => 'Quick add',
        'edit' => 'Edit expense',
        'duplicate' => 'Duplicate expense',
    ],

    'filters' => [
        'title' => 'Filters',
        'search' => 'Search description, reference or beneficiary…',
        'period' => 'Period',
        'category' => 'Category',
        'include_children' => 'Include sub-categories',
        'payment_method' => 'Payment method',
        'type' => 'Category type',
        'beneficiary' => 'Beneficiary',
        'amount_from' => 'Amount from',
        'amount_to' => 'Amount to',
        'summary' => '{1} One matching expense|[2,*] :count matching expenses',
    ],

    'empty' => [
        'title' => 'No expenses',
        'body' => 'Record your first expense, or loosen the filters if you are looking for an older one.',
        'no_matches' => 'No expense matches these filters. Widen the period, or loosen a condition.',
    ],

    'messages' => [
        'created' => 'The expense has been recorded.',
        'updated' => 'Changes to the expense have been saved.',
        'deleted' => 'The expense has been deleted.',
        'restored' => 'The expense has been restored.',
        'confirm_delete' => 'The expense will be deleted recoverably and can be restored from the trash.',
        'deleted_undo' => 'An expense of :amount under :category has been deleted.',
    ],

    'trash' => [
        'title' => 'Deleted expenses',
        'empty' => 'No deleted expenses.',
    ],

    'errors' => [
        'non_positive_amount' => 'An expense amount must be greater than zero.',
        'missing_category' => 'An expense must be filed under a category.',
    ],
];
