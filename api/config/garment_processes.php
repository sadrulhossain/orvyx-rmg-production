<?php

/*
|--------------------------------------------------------------------------
| Processes per garment type
|--------------------------------------------------------------------------
|
| The ordered list of sewing processes a line setup is entered against. These are the defaults; the planner's
| overrides live in the database (garment_processes). `complicated` is the asterisk of the source sheet (its meaning
| is still to be confirmed); the planner can flag a process `delicate` as well. Both only show a hint.
|
*/

$process = fn (string $name, bool $complicated = false) => ['name' => $name, 'complicated' => $complicated];

return [

    'defaults' => [
        'woven_shirt' => [
            'hem' => $process('Hem'),
            'cuff' => $process('Cuff', true),
            'front' => $process('Front'),
            'back' => $process('Back'),
            'right_sleeve' => $process('Right sleeve'),
            'left_sleeve' => $process('Left sleeve'),
            'back_front_join' => $process('Back and front join', true),
            'collar_making' => $process('Collar making', true),
            'collar_band' => $process('Collar band', true),
            'collar_joint' => $process('Collar joint', true),
            'pocket' => $process('Pocket', true),
        ],
    ],

];
