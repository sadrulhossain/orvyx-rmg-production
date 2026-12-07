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

    /* Dashboards poll the hourly aggregates at this interval. */
    'dashboard_refresh_seconds' => 30,

];
