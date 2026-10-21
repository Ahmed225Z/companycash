<?php

/*
| Reports, plus the export and import wording they share. The import step
| names follow the order the flow actually takes: upload, map the columns,
| preview, then confirm — nothing is written before the preview.
*/

return [
    'title' => 'Reports',
    'subtitle' => 'Ready-to-export reports that follow the current filters and language.',

    'types' => [
        'expenses' => 'Expenses report',
        'categories' => 'Categories report',
        'monthly' => 'Monthly report',
        'yearly' => 'Yearly report',
        'beneficiaries' => 'Beneficiaries report',
        'subscriptions' => 'Subscriptions report',
        'limits' => 'Limits and overruns report',
    ],

    'filters' => [
        'period' => 'Period',
        'category' => 'Category',
        'group_by' => 'Group by',
        'group_by_category' => 'Category',
        'group_by_month' => 'Month',
        'group_by_payment_method' => 'Payment method',
        'group_by_beneficiary' => 'Beneficiary',
    ],

    'totals' => [
        'grand_total' => 'Grand total',
        'subtotal' => 'Subtotal',
        'rows' => '{1} One row|[2,*] :count rows',
    ],

    'generated_at' => 'Generated :date',
    'period_line' => 'Period: :from to :to',
    'no_data' => 'No data in this period to report on.',

    'export' => [
        'title' => 'Export',
        'subtitle' => 'An export covers exactly what the current filters show.',
        'excel' => 'Excel (.xlsx)',
        'csv' => 'CSV',
        'pdf' => 'PDF',
        'json' => 'Backup (JSON)',
        'json_hint' => 'A full copy: categories, expenses, limits and settings.',
        'queued' => 'This file is large and is being prepared in the background — we will tell you when it is ready.',
        'ready' => 'Your file is ready to download.',
        'template' => 'Download a blank template',
    ],

    'import' => [
        'title' => 'Import',
        'subtitle' => 'Takes Excel, CSV and JSON. No row is written before you have seen the preview.',

        'steps' => [
            'upload' => 'Upload the file',
            'mapping' => 'Map the columns',
            'preview' => 'Preview',
            'confirm' => 'Confirm',
        ],

        'file' => 'File',
        'file_hint' => 'Accepted formats: xlsx, csv, json.',
        'target' => 'What this file holds',

        'mapping' => [
            'title' => 'Match the file columns to the system fields',
            'column' => 'File column',
            'field' => 'System field',
            'ignore' => 'Ignore this column',
            'unmapped' => 'Required fields not mapped yet: :fields',
        ],

        'preview' => [
            'title' => 'Preview of the first :count rows',
            'valid' => '{1} One valid row|[2,*] :count valid rows',
            'invalid' => '{0} No errors|{1} One row has an error|[2,*] :count rows have errors',
            'nothing_written' => 'Nothing has been written to the database yet.',
        ],

        'options' => [
            'create_missing' => 'Create missing categories automatically',
            'create_missing_hint' => 'A sub-category can be written as "Advances > Ahmed Ashraf".',
            'all_or_nothing' => 'Cancel the whole import if any row fails',
        ],

        'result' => [
            'title' => 'Import result',
            'succeeded' => '{1} One row imported|[2,*] :count rows imported',
            'failed' => '{0} No row failed|{1} One row failed|[2,*] :count rows failed',
            'download_errors' => 'Download the error file',
            'rolled_back' => 'The import was cancelled in full and nothing changed.',
        ],

        'statuses' => [
            'pending' => 'Pending',
            'previewed' => 'Previewed',
            'imported' => 'Imported',
            'failed' => 'Failed',
        ],

        'batches' => [
            'title' => 'Import history',
            'file_name' => 'File',
            'type' => 'Type',
            'status' => 'Status',
            'empty' => 'No imports yet.',
        ],

        'errors' => [
            'row' => 'Row :row: :reason',
            'unreadable_file' => 'This file cannot be read — check the format and upload it again.',
            'empty_file' => 'The file has no rows.',
            'unknown_category' => '":name" does not exist, and creating missing categories is turned off.',
        ],
    ],
];
