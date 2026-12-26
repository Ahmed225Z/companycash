<?php

/*
| The accounts: where the company's money actually sits (§3-5) — the safe,
| each bank account, the card, the wallet, InstaPay. They replaced the
| payment method in P12.5, and the difference is that an account has a
| balance where a method was only a word on a row.
|
| Their card lives on the settings screen, because §4's matrix has no row
| for the accounts.
*/

return [
    'title' => 'Accounts',
    'subtitle' => 'Where money moves from: the safe, each bank account, the card, the wallet. Every expense comes out of one of these, and the default account answers when nobody says which.',

    'columns' => [
        'account' => 'Account',
        'spending' => 'Paid out of it',
    ],

    'fields' => [
        'name_ar' => 'Name in Arabic',
        'name_en' => 'Name in English',
        'type' => 'Kind',
    ],

    'hints' => [
        'type' => 'A cash box, a bank account, a wallet or InstaPay — the kind says what sort of place it is, the name says which one.',
    ],

    'state' => [
        'default' => 'Default',
        'inactive' => 'Switched off',
    ],

    'no_spending' => 'Nothing yet',

    'actions' => [
        'create' => 'Add an account',
        'make_default' => 'Make default',
        'activate' => 'Switch on',
        'deactivate' => 'Switch off',
    ],

    'form' => [
        'create' => 'New account',
        'edit' => 'Edit account',
        'subtitle' => 'The name and the kind. Switching off and making default are on the row itself.',
    ],

    'confirm_delete' => 'Delete the account “:name”?',

    'messages' => [
        'created' => 'The account “:name” has been added.',
        'saved' => 'The account “:name” has been saved.',
        'deleted' => 'The account “:name” has been deleted.',
        'activated' => 'The account “:name” is on again.',
        'deactivated' => 'The account “:name” is switched off — the expenses already filed against it stay where they are.',
        'default' => '“:name” is now the default account.',
    ],

    'errors' => [
        'in_use' => 'The account “:name” has :count movements filed against it, so it cannot be deleted — switch it off instead and it stops being offered while its movements stay where they are.',
        'is_default' => '“:name” is the default account: an expense that names none is filed against it, so it can be neither deleted nor switched off. Make another account the default first.',
        'last_active' => 'This is the last account still on — one has to stay, or the next expense has nowhere to come out of.',
    ],
];
