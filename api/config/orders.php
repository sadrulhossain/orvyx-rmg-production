<?php

/*
|--------------------------------------------------------------------------
| Orders and styles
|--------------------------------------------------------------------------
|
| Records store the key, never the label.
|
*/

return [

    'packing_methods' => [
        'solid' => 'One colour, one size per carton',
        'size_ratio' => 'One colour, sizes by ratio',
        'assorted' => 'Assorted colours and sizes by ratio',
    ],

    'document_kinds' => [
        'tech_pack' => 'Tech pack',
        'measurement' => 'Measurement sheet',
        'purchase_order' => 'Buyer purchase order',
        'inspection' => 'Inspection report',
        'other' => 'Other',
    ],

    /* Accepted attachment types, checked against the name and the content. */
    'document_extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'xlsx', 'xls', 'docx', 'doc', 'csv', 'txt', 'zip'],

    /* Statuses in which quantities, bill of materials and certifications may still change. */
    'editable_statuses' => ['draft', 'confirmed'],

    'max_batches' => 20_000,

    /* How far above the ordered quantity a colour and size may be packed. */
    'over_packing_percent' => 0,

];
