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

    'preferences' => [
        'title' => 'Preferences',
        'language' => 'Preferred language',
        'language_hint' => 'This browser only. The language the system opens in is a setting.',
    ],
];
