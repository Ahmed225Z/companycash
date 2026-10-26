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
    'dashboard_placeholder' => 'The full dashboard with statistics and charts is built in phase P7.',
    'categories' => 'Categories',
    'expenses' => 'Expenses',
    'limits' => 'Limits',
    'reports' => 'Reports',
    'settings' => 'Settings',
    'trash' => 'Trash',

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
        'add' => 'Add',
        'save' => 'Save',
        'save_and_new' => 'Save and add another',
        'cancel' => 'Cancel',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'restore' => 'Restore',
        'confirm' => 'Confirm',
        'apply' => 'Apply',
        'reset' => 'Reset',
        'search' => 'Search',
        'clear_filters' => 'Clear filters',
        'export' => 'Export',
        'import' => 'Import',
        'download' => 'Download',
        'upload' => 'Upload a file',
        'print' => 'Print',
        'copy' => 'Copy',
        'back' => 'Back',
        'retry' => 'Try again',
        'undo' => 'Undo',
        'details' => 'View details',
        'more' => 'More',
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
        'created' => 'Added.',
        'updated' => 'Changes saved.',
        'deleted' => 'Deleted.',
        'restored' => 'Restored.',
        'confirm_delete' => 'Confirm deletion',
        'irreversible' => 'This step cannot be undone.',
        'loading' => 'Loading…',
        'saving' => 'Saving…',
        'empty' => 'Nothing here yet.',
        'error' => 'Something went wrong. Please try again.',
    ],
];
