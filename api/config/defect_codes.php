<?php

/*
|--------------------------------------------------------------------------
| Defect codes (defaults)
|--------------------------------------------------------------------------
|
| The database overrides these defaults. Records store the key. These rest on
| assumptions and are to be checked against a factory's inspection sheet.
|
*/

return [

    'categories' => [
        'sewing' => 'Sewing',
        'fabric' => 'Fabric',
        'measurement' => 'Measurement',
        'decoration' => 'Print and embroidery',
        'finishing' => 'Finishing',
        'trim' => 'Trims',
        'safety' => 'Safety',
    ],

    'severities' => [
        'minor' => 'Minor',
        'major' => 'Major',
        'critical' => 'Critical',
    ],

    'reject_grades' => [
        'b' => 'B grade (sellable second)',
        'c' => 'C grade (scrap)',
    ],

    'defaults' => [
        'skipped_stitch' => ['label' => 'Skipped stitch', 'category' => 'sewing', 'severity' => 'major'],
        'broken_stitch' => ['label' => 'Broken stitch', 'category' => 'sewing', 'severity' => 'major'],
        'open_seam' => ['label' => 'Open seam', 'category' => 'sewing', 'severity' => 'major'],
        'puckering' => ['label' => 'Puckering', 'category' => 'sewing', 'severity' => 'minor'],
        'uneven_stitch' => ['label' => 'Uneven stitch', 'category' => 'sewing', 'severity' => 'minor'],
        'needle_damage' => ['label' => 'Needle damage', 'category' => 'sewing', 'severity' => 'critical'],
        'fabric_hole' => ['label' => 'Hole', 'category' => 'fabric', 'severity' => 'critical'],
        'shade_variation' => ['label' => 'Shade variation', 'category' => 'fabric', 'severity' => 'major'],
        'slub' => ['label' => 'Slub or yarn fault', 'category' => 'fabric', 'severity' => 'minor'],
        'measurement_out' => ['label' => 'Out of measurement', 'category' => 'measurement', 'severity' => 'major'],
        'print_defect' => ['label' => 'Print or embroidery fault', 'category' => 'decoration', 'severity' => 'major'],
        'stain' => ['label' => 'Stain or oil mark', 'category' => 'finishing', 'severity' => 'major'],
        'uncut_thread' => ['label' => 'Uncut thread', 'category' => 'finishing', 'severity' => 'minor'],
        'pressing_fault' => ['label' => 'Pressing fault', 'category' => 'finishing', 'severity' => 'minor'],
        'missing_trim' => ['label' => 'Missing button, label or trim', 'category' => 'trim', 'severity' => 'major'],
        'broken_needle_metal' => ['label' => 'Metal or broken needle found', 'category' => 'safety', 'severity' => 'critical'],
    ],

];
