<?php

/*
| The expenses screen: the table, its filters, the form and the quick-add
| row. The 'errors' group is raised by the domain layer (ExpenseException).
*/

return [
    'title' => 'Expenses',
    'subtitle' => 'Every recorded expense, newest date spent first.',

    'columns' => [
        'date' => 'Date',
        'category' => 'Category',
        'description' => 'Description',
        'beneficiary' => 'Beneficiary',
        'account' => 'Account',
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
        'employee' => 'Employee',
        'category' => 'Category',
        'department' => 'Department',
        'department_from_category' => 'From the category',
        'title' => 'Description',
        'amount' => 'Amount',
        'currency' => 'Currency',
        'spent_at' => 'Date spent',
        'account' => 'Account',
        'is_capital_funded' => 'Paid out of capital',
        'reference' => 'Reference',
        'beneficiary' => 'Beneficiary',
        'notes' => 'Notes',
        'attachment' => 'Attachment',
    ],

    'hints' => [
        'employee' => 'Whose salary or advance this is. An advance comes off the salary of its month.',
        'title' => 'Optional — a short line to tell this expense apart in the table.',
        'beneficiary' => 'Who the money went to — this is what the advances ranking reports on.',
        'reference' => 'Invoice, receipt or transfer number.',
        'account' => 'Which safe or account the money came out of — the default one is already chosen.',
        'spent_at' => 'The day the money actually left; every statistic is grouped by it.',
        'department' => 'Comes down from the category — change it where this expense was for another team.',
        'is_capital_funded' => 'Paid by an owner or a partner directly rather than out of company money. It still counts as an expense; the net position of the company is what tells the two apart.',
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
        'search' => 'Search categories by name or code…',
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
        'uploading' => 'Uploading…',
    ],

    'actions' => [
        'add' => 'Add expense',
        'edit' => 'Edit expense',
    ],

    'filters' => [
        'search' => 'Search description, reference or beneficiary…',
        'period' => 'Period',
        'category' => 'Category',
        'department' => 'Department',
        'include_children' => 'Include sub-categories',
        'account' => 'Account',
        'beneficiary' => 'Beneficiary',
        'amount_from' => 'Amount from',
        'amount_to' => 'Amount to',
    ],

    'empty' => [
        'title' => 'No expenses',
        'body' => 'Record your first expense, or loosen the filters if you are looking for an older one.',
        'no_matches' => 'No expense matches these filters. Widen the period, or loosen a condition.',
    ],

    'confirm_approve' => 'Approve this expense of :amount? It goes into the reports and the limits at once.',
    'waiting' => '{1} One expense of :amount is waiting for approval and is not in the total.|[2,*] :count expenses worth :amount are waiting for approval and are not in the total.',

    'messages' => [
        'created' => 'The expense has been recorded.',
        'waiting' => 'Recorded, and waiting for approval — it stays out of the reports and the limits until then.',
        'updated' => 'Changes to the expense have been saved.',
        'deleted' => 'The expense has been deleted.',
        'restored' => 'The expense has been restored.',
        'confirm_delete' => 'The expense will be deleted recoverably and can be restored from the trash.',
        'deleted_undo' => 'An expense of :amount under :category has been deleted.',
    ],

    'errors' => [
        'category_trashed' => '“:name” is in the trash and the system files under it. Restore it first.',
        'non_positive_amount' => 'An expense amount must be greater than zero.',
        'missing_category' => 'An expense must be filed under a category.',
        'missing_department' => 'There is no department to file this expense under — none is defined.',
        'missing_account' => 'There is no account to pay this expense from — none is defined.',
        'system_generated' => 'This expense was raised by the system and cannot be edited or deleted by hand — change the decision behind it instead.',
    ],
];
