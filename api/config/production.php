<?php

/*
|--------------------------------------------------------------------------
| Production rules
|--------------------------------------------------------------------------
|
| Fixed calculation rules. A batch is one size and one shade lot.
|
*/

return [

    'batch_size' => 12,

    /* Line capacity and targets. Days of the week without work: 0 is Sunday, 5 is Friday. */
    'hours_per_day' => 8,
    'weekly_holidays' => [5],
    'default_efficiency_percent' => 60,

    /* What happens to a faulty piece. */
    'defect_actions' => [
        'repaired' => 'Repaired on the spot',
        'rework' => 'Send for rework',
        'rejected' => 'Reject',
    ],

    /* Dashboards poll the hourly aggregates at this interval. */
    'dashboard_refresh_seconds' => 30,

];
