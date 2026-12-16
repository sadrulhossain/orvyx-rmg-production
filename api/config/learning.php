<?php

/*
|--------------------------------------------------------------------------
| Learning from finished orders
|--------------------------------------------------------------------------
*/

return [

    /* A line is past its ramp-up from the first day whose hourly rate reaches this share of its best day. */
    'steady_percent' => 90,

    /* Orders in these statuses are finished; one marked abnormal is left out. */
    'finished' => ['packed', 'delivered', 'closed'],

    /* What the planner can type over, and whether it is per process (p), per day (d) or for the garment type. */
    'kinds' => ['rate' => null, 'mmp' => 'p', 'smv' => 'p', 'ramp' => 'd'],

];
