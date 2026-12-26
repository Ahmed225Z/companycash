<?php

/*
| The base data (§5): the services the company sells, the kinds of cost
| that belong to a client, the channels clients come from, and the
| exchange rates.
|
| The screen sits behind the wide half of row 5 of §4 ("the clients and
| the services"), so the office manager maintains these lists and the
| salesperson never sees the screen. One field inside it is narrower
| still: the tax on revenue is row 8 — the manager's alone.
*/

return [
    'title' => 'Base data',
    'subtitle' => 'The lists the income screen chooses from: the services, the kinds of direct cost, the client sources and the exchange rates. The accounts stayed on the settings screen, where P12.5 put them.',

    'fields' => [
        'name_ar' => 'Name in Arabic',
        'name_en' => 'Name in English',
        'is_active' => 'Offered',
    ],

    'state' => [
        'inactive' => 'Not offered',
    ],

    'services' => [
        'title' => 'Services',
        'since' => 'since :date',
        'subtitle' => 'What the company sells. One income movement is one service (§6), and every service names the team that delivers it — which is what makes a profit per department possible.',

        'columns' => [
            'service' => 'Service',
        ],

        'fields' => [
            'department' => 'Department',
            'net_rule' => 'Cost equation',
            'tax_rate' => 'Tax on revenue',
            'tax_from' => 'Rate applies from',
            'is_recurring' => 'Recurring service',
        ],

        'hints' => [
            'department' => 'The team that delivers it. The service’s income is read against this department in §10’s reports.',
            'tax_rate' => 'A percentage of the collected amount. Zero until somebody says otherwise (§6-أ), and the figure it produces is stored on the movement — so changing it never moves an old number.',
            'net_rule' => '§6-أ: whether a direct cost line is taken as the amount it is, or multiplied by the two advertising figures (the value added tax and the extra discount). The multipliers themselves are settings with a date of effect.',
            'is_recurring' => 'Its income comes back every month, like hosting or monthly management. Counted in the recurring income indicator.',
            'net_rule_locked' => 'This rule moves money, and §4 keeps the settings with the manager — so it is shown here and not editable.',
            'tax_rate_locked' => 'This is a tax, and §4 keeps the taxes with the manager — so it is shown here and not editable.',
            'tax_from' => 'The rate carries a date of effect: movements before this day keep the old one.',
            'is_active' => 'A service that is no longer offered leaves the income screen and keeps its movements.',
        ],

        'actions' => [
            'create' => 'Add service',
        ],

        'form' => [
            'create' => 'New service',
            'edit' => 'Edit service',
            'subtitle' => 'The two names, the department, and the tax on revenue. The code is generated from the English name and does not change afterwards.',
        ],

        'confirm_delete' => 'Delete the service “:name”?',

        'messages' => [
            'created' => 'The service “:name” was added.',
            'saved' => 'The service “:name” was saved.',
            'deleted' => 'The service “:name” was deleted.',
        ],

        'errors' => [
            'in_use' => 'There are :count movements (income or receivables) on “:name”, so this service cannot be deleted — switch it off instead, and it leaves the income form while its movements stay in the §10 reports.',
        ],
    ],

    'cost_types' => [
        'title' => 'Direct cost types',
        'subtitle' => 'A cost that belongs to one client is recorded inside the income movement and never in the company’s own spending (principles 1 and 3). This is the closed list of what such a cost can be.',

        'columns' => [
            'type' => 'Type',
        ],

        'fields' => [
            'services' => 'Services',
        ],

        'hints' => [
            'services' => 'The type is offered on the income screen for the services chosen here. Choosing none means every service, which is what “other” is for.',
            'is_active' => 'A switched-off type leaves the new cost lines and keeps the old ones.',
        ],

        'every_service' => 'Every service',

        'actions' => [
            'create' => 'Add type',
        ],

        'form' => [
            'create' => 'New cost type',
            'edit' => 'Edit cost type',
            'subtitle' => 'The two names, and the services it is offered on.',
        ],

        'confirm_delete' => 'Delete the type “:name”?',

        'messages' => [
            'created' => 'The type “:name” was added.',
            'saved' => 'The type “:name” was saved.',
            'deleted' => 'The type “:name” was deleted.',
        ],

        'errors' => [
            'in_use' => 'There are :count cost lines of kind “:name”, so it cannot be deleted — switch it off instead, and the client costs report keeps its lines.',
        ],
    ],

    'rates' => [
        'title' => 'Exchange rates',
        'subtitle' => 'The last recorded rate for each currency against :currency. This is a record that suggests a figure to the income screen, not a source that computes one: every movement stores the rate it was entered with and never changes it (principle 6).',

        'fields' => [
            'currency' => 'Currency',
            'rate' => 'Rate',
            'date' => 'Date',
        ],

        'hints' => [
            'rate' => 'How many :currency one unit of this currency is worth.',
            'date' => 'The day the rate is for. Recording the same currency for the same day again corrects that row rather than adding a second one.',
        ],

        'actions' => [
            'create' => 'Record a rate',
            'correct' => 'Correct',
        ],

        'form' => [
            'title' => 'Exchange rate',
            'subtitle' => 'The currency, the rate and the day.',
        ],

        'empty' => [
            'title' => 'No rates recorded',
            'body' => 'Record the first currency’s rate, and the income screen will offer it on the first movement in that currency.',
        ],

        'confirm_delete' => 'Delete the recorded :currency rate?',

        'messages' => [
            'saved' => 'The :currency rate was recorded.',
            'deleted' => 'The :currency rate was deleted.',
        ],
    ],
];
