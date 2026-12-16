<?php

/*
|--------------------------------------------------------------------------
| Costing and quotation
|--------------------------------------------------------------------------
|
| Records store the key, never the label.
|
*/

return [

    /* Cost of manufacturing, per batch. How they are derived is not known yet, so they are entered. */
    'cost_heads' => [
        'building' => 'Building',
        'machinery' => 'Machinery and equipment',
        'utility' => 'Utility',
        'salary' => 'Salary and wages',
        'commercial' => 'Commercial',
        'transport' => 'Transport and vehicle',
        'risk' => 'Risk assessment',
    ],

    /* Goods priced as one amount per batch, offered on a new quotation. */
    'lump_sums' => ['Wash', 'Carton and poly', 'Board', 'Hang tag', 'Safety pins and clips'],

    /* The quoted unit price is the calculated one rounded up to a multiple of this amount. */
    'price_step' => '0.10',

];
