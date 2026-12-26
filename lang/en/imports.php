<?php

/*
| The import: the upload, the column mapping, the dry run and what came
| of it. Column names are read from the expenses screen's own group — a
| column called "the amount" on screen is called the same thing in a
| file — so what is here is only what the import adds of its own.
|
| The row-level reasons under 'errors' are written to be read next to a
| row number in a spreadsheet, so each one names the value it could not
| read rather than the rule it broke.
*/

return [
    'title' => 'Import from a file',
    'subtitle' => 'Expenses, income, payroll and capital out of Excel, CSV or JSON — previewed, and only then written.',

    'formats' => [
        'xlsx' => 'Excel (.xlsx)',
        'csv' => 'CSV (.csv)',
        'json' => 'JSON (.json)',
    ],

    'mark' => 'Imported',

    // The five templates of §11 and Annex C.
    'kinds' => [
        'title' => 'What are you importing',
        'expenses' => 'Expenses',
        'income_detailed' => 'Detailed income',
        'income_monthly' => 'Monthly income totals',
        'payroll' => 'Payroll',
        'capital_assets_receivables' => 'Capital, assets and receivables',
    ],

    'kind_hints' => [
        'expenses' => "A row for each expense. The category by name, path or code; an empty department takes the category's own.",
        'income_detailed' => 'A row for each collection. Service: Development, SMM, SEM, Hosting, Identity or Media. Cost type: ad_spend, domain, hosting, photography, freelancer, printing or other. A new client is made once you confirm.',
        'income_monthly' => 'A row for each month and service with its net income, for the years with no detail. Filed under the client “إجمالي مستورد”.',
        'payroll' => 'A row for each employee in each month (a month looks like 2025-05). The employee has to be on the employees screen already, even if they have left.',
        'capital_assets_receivables' => 'Type: capital_deposit, capital_withdraw, asset_purchase, asset_sale or receivable. A receivable needs a client.',
    ],

    'columns_line' => 'Columns: :columns',
    'monthly_description' => 'Net income for :month',
    'conflict' => ':service — :month (:count imported movements)',

    'steps' => [
        'upload' => 'The file',
        'map' => 'The columns',
        'preview' => 'The preview',
        'done' => 'The result',
    ],

    'upload' => [
        'title' => 'Choose a file',
        'hint' => 'Excel, CSV or JSON, up to :count MB. The first row is read as the headings.',
        'reading' => 'Reading the file…',
        'template' => 'Start from the empty template',
        'template_hint' => 'One sheet called data, headings in the first row. Dates like 2025-03-15, figures only in the amounts, and no total rows.',
        'backup' => 'A full backup is recognised on its own, and restoring from one replaces everything that is here.',
    ],

    'map' => [
        'title' => 'Which column is which',
        'subtitle' => 'Guessed from the headings — correct anything that is wrong. The date, the category and the amount are needed; the rest are optional.',
        'column' => 'Column :number',
        'ignore' => 'Not imported',
        'create_missing' => 'Create categories the file names but the system does not have',
        'create_missing_hint' => 'Off, and a row naming an unknown category is refused instead.',
        'action' => 'Preview',
    ],

    // Said once, next to the field it is about, instead of in a help page
    // nobody opens.
    'hints' => [
        'spent_at' => 'Any common spelling of a date, including what Excel writes.',
        'category' => 'A path, written with an arrow — for example "Advances > Ahmed Ashraf".',
        'amount' => 'Digits with or without separators; a currency symbol in the cell is ignored.',
        'account' => 'The name of the account it was paid from — the safe, the bank, the card or the wallet, in either language. Empty means the default account.',
    ],

    'preview' => [
        'title' => 'What would be imported',
        'subtitle' => 'Nothing has been written yet. These are the first :count rows as this import reads them.',
        'rows' => 'Rows in the file',
        'valid' => 'Would be imported',
        'invalid' => 'Would be refused',
        'clean' => 'Every row in the file can be imported.',
        'dirty' => ':count rows cannot be imported. What happens to the rest is the choice below.',
        'new_categories' => ':count categories would be created',
        'new_remaining' => 'and :count more',
        'refused' => 'Refused rows',
        'listed' => 'The first :count of them — the file below has every one.',
        'error_file' => 'Download the reasons',
        'status' => 'Row',
        'ok' => 'Ready',
        'bad' => 'Refused',
        'new' => 'New',
        'action' => 'Import now',
        'back' => 'Back to the columns',
    ],

    'template_preview' => [
        'subtitle' => 'Nothing has been written yet. The whole file was tried and taken back, so what is below is what would happen.',
        'new_clients' => ':count new clients would be made: :names',
        'more' => 'and :count more',
        'conflicts' => 'These months have been imported before',
        'replace' => 'Replace what was imported',
        'replace_hint' => 'The older movements of the same month and service go to the trash, and the rows of this file take their place.',
        'back' => 'Choose another file',
    ],

    'reconciliation' => [
        'title' => 'Reconciliation',
        'subtitle' => "The file's total beside the system's for the same months. A refused row shows here as a difference.",
        'matches' => 'The file and the system agree in every month.',
        'differs' => 'The file and the system differ in :count places.',
        'year' => 'Year',
        'month' => 'Month',
        'group' => 'Service or type',
        'file' => 'File',
        'system' => 'System',
        'difference' => 'Difference',
    ],

    'batches' => [
        'title' => 'Imported files',
        'subtitle' => 'Every file that came in, and who brought it. Cancelling takes all of its rows out at once.',
        'empty' => 'Nothing has been imported yet.',
        'file' => 'File',
        'rows' => 'Rows',
        'cancelled' => 'Cancelled',
        'cancel' => 'Cancel the import',
        'cancel_body' => 'Its expenses and income go to the trash; its payroll, capital and receivables are removed. The clients it introduced stay.',
        'reason' => 'Reason for cancelling',
        'gone' => 'Import cancelled: :count rows taken out.',
    ],

    'modes' => [
        'all' => 'All or nothing',
        'all_hint' => 'One bad row, and nothing at all is written. The file is fixed and sent again.',
        'partial' => 'Import what is valid',
        'partial_hint' => 'The good rows are written and the refused ones are listed to re-enter.',
    ],

    'restore' => [
        'title' => 'This file is a full backup',
        'subtitle' => 'A backup is not merged — it is put back. Everything the system holds now is replaced by what is in the file.',
        'warning' => 'Every category, expense, limit override and setting that is here now is deleted and replaced. There is no way back from this other than another backup.',
        'holds' => 'Taken from :file',
        'action' => 'Restore and replace everything',
        'cancel' => 'Choose another file',
    ],

    'done' => [
        'imported' => 'Import finished',
        'rolled_back' => 'Nothing was imported',
        'restored' => 'The backup is back',
        'rows' => 'Rows read',
        'written' => 'Rows written',
        'failed' => 'Rows refused',
        'categories' => 'Categories created',
        'rolled_back_why' => 'A row could not be imported and the whole file was set to be all or nothing, so everything it had written was undone.',
        'partial_why' => 'The refused rows are listed below, and the file of reasons has every one of them.',
        'restored_counts' => ':accounts accounts, :categories categories, :expenses expenses, :overrides limit overrides, :settings settings, :clients clients and :income income movements were put back.',
        'again' => 'Import another file',
    ],

    'report' => [
        'row' => 'Row',
        'reason' => 'Reason',
        'truncated' => 'and :count more rows that were refused for reasons like these',
    ],

    'messages' => [
        'imported' => ':count rows were imported.',
        'rolled_back' => 'Nothing was written — the file has rows that cannot be imported.',
        'restored' => 'The backup has been restored.',
    ],

    'errors' => [
        'separator' => ' · ',
        'format' => ':file is not a file this import reads. Excel, CSV and JSON are.',
        'unreadable' => 'This file could not be read. It may be damaged, or not be the format its name says.',
        'empty' => 'There is nothing in this file to import — no heading row, or no rows under it.',
        'unmapped' => 'Choose the column holding :field.',
        'columns_missing' => 'The file is missing columns: :columns. Start from the blank template.',
        'total_row' => 'A total row — the system adds up its own totals',
        'repeated' => 'The same as row :row',
        'already_imported' => 'Imported before, with the same details',
        'imported_before' => ':service in :month was imported before — turn replacing on if this file is newer',
        'detailed_exists' => ':service in :month was imported in detail, and detail comes before a total',
        'bad_month' => 'The month :value cannot be read',
        'negative' => 'The value :value is below zero',
        'bad_currency' => 'The currency :value is not one the system uses',
        'missing_rate' => 'Write the rate of :currency in the fx_rate column',
        'cost_type_missing' => 'There is a cost amount with no type',
        'nothing_paid' => 'Nothing to pay :value',
        'unknown_type' => 'The type :value is not one of the allowed ones',
        'unknown_service' => 'No service is called :value',
        'unknown_cost_type' => 'No cost type is called :value',
        'unknown_department' => 'No department is called :value',
        'unknown_source' => 'No client source is called :value',
        'unknown_employee' => 'No employee is called :value — add them on the employees screen first',
        'ambiguous_service' => 'More than one service is called :value',
        'ambiguous_cost_type' => 'More than one cost type is called :value',
        'ambiguous_department' => 'More than one department is called :value',
        'ambiguous_source' => 'More than one source is called :value',
        'ambiguous_employee' => 'More than one employee is called :value — write their number from the employees screen',
        'missing' => ':field is empty',
        'bad_date' => 'the date :value cannot be read',
        'closed_month' => 'the date :value is in a closed month — open the month first, or record the movement on screen with a reason',
        'bad_amount' => 'the amount :value is not a number',
        'not_positive' => 'the amount :value is not greater than zero',
        'bad_account' => 'the account :value is not one of this system’s accounts',
        'unknown_category' => 'there is no category :path, and creating what is missing is turned off',
        'ambiguous_category' => 'more than one category is called :name — write the path to the one meant',
        'too_deep' => ':path is deeper than the :max levels a category tree holds',
    ],
];
