<?php

/*
| Income: the money coming in (§6). One movement is one client and one
| service, it is recorded at the total the client actually paid, and the
| system computes and stores the direct costs, the tax and the net
| (principle 2).
|
| P12.9 built the tables and the net engine; P12.10 built the screen: the
| recording, the edit, the delete to the trash, and the summary box worked
| out by the same call that saves.
*/

return [
    'title' => 'Income',
    'subtitle' => 'Every collection from a client for a service, with its direct costs and the net the system worked out and stored.',

    'count' => '{0} No movements|{1} One movement|[2,*] :count movements',
    'totals' => 'Total :amount · Costs :costs · Net :net',

    'waiting' => '{1} One movement of :amount is waiting for approval and is not in the figures above.|[2,*] :count movements worth :amount are waiting for approval and are not in the figures above.',

    'filters' => [
        'search' => 'Search the description or the client…',
    ],

    'columns' => [
        'date' => 'Date',
        'movement' => 'Client and description',
        'collected' => 'Collected',
        'net' => 'Net',
    ],

    'fields' => [
        'collected_at' => 'Collected on',
        'client' => 'Client',
        'service' => 'Service',
        'status' => 'Status',
        'description' => 'Description',
        'amount' => 'Amount collected',
        'currency' => 'Currency',
        'fx_rate' => 'Exchange rate',
        'account' => 'Collected into',
        'salesperson' => 'Salesperson',
        'is_tax_invoice' => 'Tax invoice',
        'attachment' => 'Invoice or transfer receipt',
        'cost_type' => 'Kind of cost',
        'cost_amount' => 'Amount',
        'cost_account' => 'Paid from',
        'vendor' => 'Vendor',
        'note' => 'Note',
    ],

    'hints' => [
        'amount' => 'The total the client actually paid — the costs are recorded below, not taken off here.',
        'fx_rate' => 'The last :currency rate recorded on or before the day: :rate (:date). Type the day\'s own rate if it differs.',
        'fx_rate_none' => 'No :currency rate is recorded before this day — type the rate of the day it was collected.',
        'salesperson' => 'The client\'s salesperson by default. The commission is worked out for this person (§9).',
        'is_tax_invoice' => 'The service\'s tax on revenue applies only to movements a tax invoice was issued for.',
        'costs' => 'Each cost that belongs to this client: the ad spend, a freelancer, printing… It is taken off the account it was paid from, and never counts as a company expense.',
        'multiplier' => 'The service\'s rule: every line × :factor (value added tax × extra discount on the day collected).',
        'attachment' => 'An image or a PDF, up to :size MB.',
    ],

    'form' => [
        'create' => 'Record a collection',
        'edit' => 'Edit a collection',
        'subtitle' => 'The client, the service and the amount, and the direct costs below them. The summary at the bottom is exactly what will be stored.',
        'sections' => [
            'movement' => 'The movement',
            'money' => 'Amount and account',
            'costs' => 'Direct costs',
            'attachment' => 'Attachment',
            'summary' => 'Summary before saving',
        ],
        'choose' => 'Choose…',
        'add_cost' => 'Add a cost line',
        'remove_cost' => 'Remove the line',
        'no_costs' => 'No direct costs on this movement.',
        'cost_line' => 'Line :number',
    ],

    'summary' => [
        'amount' => 'Total',
        'costs' => 'Direct costs',
        'tax' => 'Tax on revenue',
        'net' => 'Net',
        'approval' => 'Above the approval threshold: this will be recorded as waiting for approval, and stays out of the reports until it is approved.',
        'waiting' => 'Choose the client and the service and type the amount, and the summary appears here.',
    ],

    'actions' => [
        'create' => 'Record income',
        'approve' => 'Approve',
    ],

    'attachment' => [
        'current' => 'A file is attached to this movement.',
        'open' => 'Open',
        'remove' => 'Remove',
        'uploading' => 'Uploading…',
    ],

    'empty' => [
        'title' => 'No income recorded yet',
        'body' => 'The first collection from a client is recorded here, and the system works out the net and stores it.',
        'no_matches' => 'No movement matches that search.',
    ],

    'messages' => [
        'created' => 'Recorded: a net of :net.',
        'updated' => 'Edited, and its net worked out again: :net.',
        'waiting' => 'Recorded, and waiting for approval — it stays out of the reports until then.',
        'approved' => 'Approved and in the reports: a net of :net.',
        'deleted' => 'The movement went to the trash and out of the figures.',
    ],

    'confirm_approve' => 'Approve this movement of :amount? It goes into the reports at once.',
    'confirm_delete' => 'Send this movement to the trash? It leaves every figure until it is restored.',

    'errors' => [
        'amount' => 'The amount collected has to be greater than zero — a movement is recorded at the total the client actually paid.',
        'client' => 'A movement has to name a client that exists: §10 reads the client report along that row.',
        'service' => 'A movement has to name a service that exists. One movement is one service (§6), and the rule the net is worked out with is read from the service row.',
        'account' => 'There is no account for the money to have been collected into, and no default one to answer — set one on the settings screen first.',
        'rate' => 'Type the :currency rate for the day it was collected. The system suggests the last recorded rate and never invents one (principle 6).',
        'receivable' => 'That receivable belongs to another client.',
        'cost' => 'A direct cost line needs a kind from the list and an amount greater than zero.',
    ],
];
