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
        'batches' => 'One batch of each colour',
        'size_ratio' => 'One colour, sizes by ratio',
        'assorted' => 'Assorted colours and sizes by ratio',
    ],

    'document_kinds' => [
        'tech_pack' => 'Tech pack',
        'measurement' => 'Measurement sheet',
        'purchase_order' => 'Buyer purchase order',
        'inspection' => 'Inspection report',
        'embroidery' => 'Embroidery design',
        'other' => 'Other',
    ],

    /* What a bill of materials quantity is counted against. */
    'bom_bases' => [
        'per_piece' => 'Per piece',
        'per_batch' => 'Per batch',
        'per_order' => 'Per order',
    ],

    /* How a requirement is rounded. 'none' keeps four decimals; 'purchase_unit' rounds up to a whole purchase unit of the item. */
    'roundings' => [
        'none' => 'No rounding',
        'up' => 'Up to a whole unit',
        'nearest_100' => 'Nearest 100',
        'nearest_1000' => 'Nearest 1000',
        'purchase_unit' => 'Up to a whole purchase unit',
    ],

    'currencies' => ['USD' => 'US dollar', 'BDT' => 'Bangladeshi taka'],

    /* Accepted attachment types, checked against the name and the content. */
    'document_extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'xlsx', 'xls', 'docx', 'doc', 'csv', 'txt', 'zip'],

    /* Statuses in which quantities, bill of materials and certifications may still change. */
    'editable_statuses' => ['draft', 'confirmed'],

    'max_batches' => 20_000,

    /* How far above the ordered quantity a colour and size may be packed. */
    'over_packing_percent' => 0,

];
