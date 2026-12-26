<?php

/*
| The person's own screen: who they are, what their role may do, and the
| language this browser reads in.
*/

return [
    'title' => 'My account',
    'subtitle' => 'Your details, and what this account is allowed to do.',

    'who' => [
        'title' => 'You',
    ],

    'abilities' => [
        'title' => 'What you may do',
        'none' => 'This account has no role yet, so it cannot reach anything. Ask the manager to set one.',
        'window' => 'You may edit or delete movements of the last :days days.',
    ],

    'password' => [
        'title' => 'Password',
        'current' => 'Current password',
        'new' => 'New password',
        'confirm' => 'Confirm new password',
        'hint' => 'At least :count characters, with an upper and a lower case letter, a number and a symbol.',
        'action' => 'Change password',
        'wrong' => 'That is not your current password.',
        'changed' => 'Your password was changed, and any other device signed in to your account was signed out.',
    ],

    'preferences' => [
        'title' => 'Preferences',
        'language' => 'Preferred language',
        'language_hint' => 'This browser only. The language the system opens in is a setting.',
    ],
];
