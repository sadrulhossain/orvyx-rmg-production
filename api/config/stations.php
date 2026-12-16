<?php

/*
|--------------------------------------------------------------------------
| Stations after sewing
|--------------------------------------------------------------------------
|
| Keys of process template stages. An order has the stations its own stages switch on. Packaging is counted from
| the cartons, so it is not entered here.
|
*/

return [

    /* Record pieces in and out per order and day. */
    'stations' => [
        'thread_cutting' => 'Thread cutting',
        'button_attach' => 'Button attach',
        'washing' => 'Wash and dry',
        'label_attach' => 'Label attach',
        'ironing' => 'Ironing',
    ],

    /* Record pieces checked and defective. */
    'qc_points' => [
        'inline_qc' => 'QC at the end of the sewing line',
        'thread_qc' => 'QC after thread cutting',
        'button_qc' => 'QC after button attach',
        'label_qc' => 'QC after label attach',
        'iron_qc' => 'QC after ironing',
    ],

    /* The check that happens on each sewing line, so it names the line. */
    'line_qc' => 'inline_qc',

];
