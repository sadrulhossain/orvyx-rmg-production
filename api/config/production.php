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

    /* Where a machine in the pool stands. Only an available machine can be put on a line. */
    'machine_statuses' => ['available' => 'Available', 'maintenance' => 'In maintenance', 'retired' => 'Retired'],

    /* How well an operator does an operation, for the skill matrix. */
    'skill_levels' => [1 => 'Learner', 2 => 'Basic', 3 => 'Skilled', 4 => 'Expert'],

    /* What happens to a faulty piece. */
    'defect_actions' => [
        'repaired' => 'Repaired on the spot',
        'rework' => 'Send for rework',
        'rejected' => 'Reject',
    ],

    /* A line is behind below this share of its target, and is alerted after this many hours worked. */
    'behind_target_percent' => 80,
    'alert_after_hours' => 2,

    /* A stage is a bottleneck when it holds at least this share of the order. */
    'bottleneck_percent' => 20,

    /* Shortages needed within this many days are listed and alerted. */
    'shortage_warning_days' => 3,

    /* Operator PINs at shared computers: wrong tries allowed, then locked for a while. */
    'pin_attempts' => 5,
    'pin_lock_minutes' => 15,

    /* Dashboards poll the hourly aggregates at this interval. */
    'dashboard_refresh_seconds' => 30,

];
