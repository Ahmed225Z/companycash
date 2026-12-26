<?php

/*
| The accounts screen: who may sign in, what each one may do, and the two
| mistakes it refuses to make.
*/

return [
    'title' => 'Accounts',
    'subtitle' => 'Who may sign in, and what each role is allowed to do.',

    'count' => '{0} No accounts yet|{1} One account|[2,*] :count accounts',

    'you' => '(you)',
    'no_role' => 'No role',

    'columns' => [
        'person' => 'Person',
        'state' => 'State',
    ],

    'fields' => [
        'name' => 'Name',
        'email' => 'Email address',
        'role' => 'Role',
        'password' => 'Password',
    ],

    'hints' => [
        'role' => 'What this role may do is set out in full on the screen behind.',
        'password' => 'At least :minimum characters, with upper and lower case, a number and a symbol.',
    ],

    'state' => [
        'active' => 'Active',
        'inactive' => 'Switched off',
    ],

    'actions' => [
        'create' => 'Add an account',
        'reset_password' => 'New password',
        'deactivate' => 'Switch off',
        'activate' => 'Switch on',
    ],

    'form' => [
        'create' => 'Add an account',
        'edit' => 'Edit the account',
        'subtitle' => 'The password is set once here; afterwards it is reset from the row.',
    ],

    'messages' => [
        'created' => 'The account for :name has been created.',
        'saved' => 'The account for :name has been saved.',
        'activated' => ':name can sign in again.',
        'deactivated' => ':name can no longer sign in.',
    ],

    'password' => [
        'title' => 'A new password',
        'subtitle' => 'It is shown once, here, and is not stored in a form anybody can read again.',
        'for' => 'Hand this to :name.',
        'once' => 'Write it down before you close this: there is no second look, only another reset.',
        'done' => 'I have written it down',
    ],

    'errors' => [
        'own_role' => 'You cannot change your own role. Another manager has to do it.',
        'own_state' => 'You cannot switch your own account off.',
        'last_manager' => 'This is the last active manager. Make somebody else a manager first.',
    ],

    'matrix' => [
        'title' => 'What each role may do',
        'subtitle' => 'Read from the system itself, so this table is what the system actually enforces.',
        'ability' => 'Permission',
        'allowed' => 'Allowed',
        'denied' => 'Not allowed',
        'window' => 'The office manager edits or deletes movements of the last :days days, and approves only what somebody else recorded; the general manager, any movement.',
    ],
];
