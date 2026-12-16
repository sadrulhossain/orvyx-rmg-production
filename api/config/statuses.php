<?php

/*
|--------------------------------------------------------------------------
| Status flows
|--------------------------------------------------------------------------
|
| flow => ['initial' => key, 'states' => [key => ['label', 'next' => [keys]]]].
| Records store the key, never the label.
|
*/

return [

    'order' => [
        'initial' => 'draft',
        'states' => [
            'draft' => ['label' => 'Draft', 'next' => ['confirmed', 'cancelled']],
            'confirmed' => ['label' => 'Confirmed', 'next' => ['planned', 'cancelled']],
            'planned' => ['label' => 'Planned', 'next' => ['in_production', 'cancelled']],
            'in_production' => ['label' => 'In production', 'next' => ['packed', 'cancelled']],
            // Set and taken back on the packing screen; deliveries set `delivered`.
            'packed' => ['label' => 'Packed', 'next' => ['delivered', 'in_production']],
            'delivered' => ['label' => 'Delivered', 'next' => ['closed', 'packed']],
            // Closing needs the general manager's approval.
            'closed' => ['label' => 'Closed', 'next' => []],
            'cancelled' => ['label' => 'Cancelled', 'next' => []],
        ],
    ],

    'quotation' => [
        'initial' => 'draft',
        'states' => [
            'draft' => ['label' => 'Draft', 'next' => ['confirmed']],
            // Confirming makes the order; the quotation is then fixed.
            'confirmed' => ['label' => 'Confirmed', 'next' => []],
        ],
    ],

    'lay' => [
        'initial' => 'draft',
        'states' => [
            'draft' => ['label' => 'Planned', 'next' => ['cut']],
            'cut' => ['label' => 'Cut', 'next' => ['draft']],
        ],
    ],

    'outsourced_job' => [
        'initial' => 'draft',
        'states' => [
            'draft' => ['label' => 'Draft', 'next' => ['sent']],
            'sent' => ['label' => 'Sent', 'next' => ['partly_received', 'received']],
            'partly_received' => ['label' => 'Partly received', 'next' => ['received']],
            'received' => ['label' => 'Received', 'next' => []],
        ],
    ],

    'rework_job' => [
        'initial' => 'open',
        'states' => [
            'open' => ['label' => 'Open', 'next' => ['done']],
            'done' => ['label' => 'Done', 'next' => []],
        ],
    ],

    'inspection' => [
        'initial' => 'pending',
        'states' => [
            'pending' => ['label' => 'Pending', 'next' => ['passed', 'failed']],
            'failed' => ['label' => 'Failed', 'next' => ['pending']],
            'passed' => ['label' => 'Passed', 'next' => []],
        ],
    ],

];
