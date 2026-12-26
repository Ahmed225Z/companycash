<?php

/*
| The clients (§5): who pays the company. This screen is row 5 of the §4
| matrix, and that row is split in two — the manager and the office manager
| read every client, the salesperson reads the ones that are theirs, which
| makes this the first working screen the sales role has ever had.
|
| The channels clients come from live here too, because they are a fact
| about the client; their card sits on the base data screen.
*/

return [
    'title' => 'Clients',
    'subtitle' => 'Who pays the company: the name, the company, the mobile, the salesperson responsible, and where they came from. Every income movement is filed against one of these.',

    'count' => '{0} No clients yet|{1} One client|[2,*] :count clients',
    'mine_only' => 'your clients only',
    'no_salesperson' => 'No salesperson',

    'columns' => [
        'client' => 'Client',
        'contact' => 'Contact',
    ],

    'filters' => [
        'search' => 'Name, company or mobile…',
    ],

    'fields' => [
        'name' => 'Name',
        'company' => 'Company',
        'phone' => 'Mobile',
        'email' => 'Email',
        'country' => 'Country',
        'default_currency' => 'Usual currency',
        'salesperson' => 'Salesperson',
        'source' => 'Source',
        'first_deal_at' => 'First deal',
        'status' => 'State',
    ],

    'hints' => [
        'company' => 'Where the client works, if anywhere. A client entered once as a person and once as their company is refused as a duplicate.',
        'phone' => 'Stored as digits, so "0100 123 4567" and "01001234567" are the same client.',
        'default_currency' => 'A suggestion for the income screen only — every movement carries its own currency and rate.',
        'first_deal_at' => 'The first time this client paid for anything, even before this system existed.',
        'salesperson' => 'The account that signs in. The commission in P14 is read through it.',
        'status' => 'A stopped client leaves the income screen’s choices and keeps every figure already behind them.',
    ],

    'actions' => [
        'create' => 'Add client',
    ],

    'form' => [
        'create' => 'New client',
        'edit' => 'Edit client',
        'subtitle' => 'The name is required; the rest is filled in as it becomes known.',
    ],

    'confirm_delete' => 'Delete the client “:name”?',

    'empty' => [
        'title' => 'No clients yet',
        'body' => 'Add the first client, and every income movement afterwards is filed against one.',
        'no_matches' => 'No client matches that.',
    ],

    'messages' => [
        'created' => 'The client “:name” was added.',
        'saved' => 'The client “:name” was saved.',
        'deleted' => 'The client “:name” was deleted.',
    ],

    'errors' => [
        'duplicate' => 'This client is already on the list: “:name”. Edit that one rather than adding it again.',
        'in_use' => 'There are :count movements (income or receivables) behind “:name”, so this client cannot be deleted — mark them stopped instead, which takes them out of the choices and leaves their income in the §10 reports.',
    ],

    'sources' => [
        'title' => 'Client sources',
        'subtitle' => 'The channels clients arrive through. A channel has to be a row rather than a typed word, because §10 divides what a channel cost by the clients it brought in.',

        'columns' => [
            'source' => 'Source',
            'clients' => 'Clients',
        ],

        'no_clients' => 'Nobody yet',

        'actions' => [
            'create' => 'Add source',
        ],

        'fields' => [
            'category' => 'Spending category',
        ],

        'hints' => [
            'category' => 'The category this channel is advertised under — the sources report divides its spending by the clients it brought.',
            'is_active' => 'A switched-off channel leaves the client form and keeps the clients already filed under it.',
        ],

        'form' => [
            'create' => 'New source',
            'edit' => 'Edit source',
            'subtitle' => 'The two names, and whether it is still offered.',
        ],

        'confirm_delete' => 'Delete the source “:name”?',

        'messages' => [
            'created' => 'The source “:name” was added.',
            'saved' => 'The source “:name” was saved.',
            'deleted' => 'The source “:name” was deleted.',
        ],

        'errors' => [
            'in_use' => '“:name” brought in :count clients, so it cannot be deleted — switch it off instead, and the channel report keeps its clients.',
        ],
    ],
];
