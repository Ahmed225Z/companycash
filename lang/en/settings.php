<?php

/*
| Settings. The field keys match App\Support\Settings::DEFAULTS one for one,
| and the group keys match its GROUPS, so the screen can be driven straight
| off those constants instead of a second list kept in step by hand.
*/

return [
    'title' => 'Settings',
    'subtitle' => 'System-wide settings: identity, language and the financial policies.',

    'groups' => [
        'general' => 'General',
        'localisation' => 'Language and display',
        'finance' => 'Finance',
    ],

    'fields' => [
        'company_name' => 'Company name',
        'company_logo' => 'Company logo',
        'default_currency' => 'Default currency',
        'default_locale' => 'Default language',
        'default_theme' => 'Default appearance',
        'numerals' => 'Numerals',
        'show_hijri' => 'Show the Hijri date',
        'fiscal_year_start_month' => 'Fiscal year starts in',
        'global_monthly_max' => 'Global monthly ceiling',
        'warn_threshold_percent' => 'Warning threshold',
    ],

    'hints' => [
        'company_logo' => 'Appears on PDF reports and in the system header.',
        'default_locale' => 'The language a new user starts in; each user can change their own.',
        'default_theme' => 'A user can override this from the appearance switch.',
        'numerals' => 'Latin numerals are the default; Arabic ones are a display choice and never affect a calculation.',
        'show_hijri' => 'Shown alongside the Gregorian date, not instead of it.',
        'global_monthly_max' => 'Leave empty if there is no ceiling on company spending as a whole.',
        'warn_threshold_percent' => 'Reaching this share of a maximum raises the "approaching the limit" warning.',
        'fiscal_year_start_month' => 'Used by the yearly reports.',
    ],

    'options' => [
        'numerals_latin' => 'Latin (0123)',
        'numerals_arabic' => 'Arabic (٠١٢٣)',
        'locale_ar' => 'العربية',
        'locale_en' => 'English',
    ],

    'messages' => [
        'saved' => 'Settings saved.',
        'logo_uploaded' => 'The company logo has been updated.',
        'logo_removed' => 'The company logo has been removed.',
        'reset' => 'That setting is back to its default.',
        'no_global_max' => 'No global monthly ceiling is set.',
    ],

    'account' => [
        'title' => 'My account',
        'theme' => 'Preferred appearance',
        'language' => 'Preferred language',
    ],
];
