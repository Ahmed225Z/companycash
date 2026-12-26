<?php

/*
| Capital and assets (§8): the owners' money in and out, the assets bought
| and sold, and the net position.
*/

return [
    'title' => 'Capital and assets',
    'subtitle' => "The owners' money in and out, and the assets bought and sold. Nothing here counts towards the profit or the expenses.",
    'all' => 'Every movement',
    'empty' => 'No capital movements recorded yet.',

    'types' => [
        'capital_deposit' => 'Capital deposit',
        'capital_withdraw' => 'Capital withdrawal',
        'asset_purchase' => 'Asset purchase',
        'asset_sale' => 'Asset sale',
    ],

    'position' => [
        'deposits' => 'Capital deposits',
        'profit' => 'Accumulated profit',
        'withdrawals' => 'Withdrawals',
        'position' => 'Net position',
    ],

    'fields' => [
        'type' => 'Type',
        'date' => 'Date',
        'party' => 'Partner or party',
        'asset' => 'Asset',
        'description' => 'Description',
        'account' => 'Account',
    ],

    'hints' => [
        'account' => 'The account the money went into or came out of. Its balance moves with it.',
    ],

    'form' => [
        'subtitle' => 'A deposit, a withdrawal, an asset bought or sold — with its date and its account.',
    ],

    'actions' => [
        'create' => 'Add a movement',
        'edit' => 'Edit the movement',
    ],

    'delete' => [
        'title' => 'Delete the movement',
        'description' => "It leaves the net position and the account's balance, and stays written in the audit trail.",
    ],

    'messages' => [
        'saved' => 'Movement saved.',
        'deleted' => 'Movement deleted.',
    ],

    'errors' => [
        'amount' => 'The amount has to be more than zero — the type says whether it came in or went out.',
    ],
];
