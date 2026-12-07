<?php

/*
|--------------------------------------------------------------------------
| Process templates (defaults)
|--------------------------------------------------------------------------
|
| A template is a network of stages per garment type:
|   stage key => label, type, after (stages that must feed it; several = parallel branches join),
|                rework_to (an earlier stage that takes back faulty work),
|                optional (may be switched off), outsourceable (may be done outside).
| The database overrides these defaults. When an order starts, its template is copied into
| the database, so a later change here never alters a running order.
| These rest on assumptions and are to be checked with a factory.
|
*/

$stage = fn (string $label, string $type, array $after = [], array $extra = []): array => ['label' => $label, 'type' => $type, 'after' => $after, ...$extra];

$optional = ['optional' => true, 'outsourceable' => true];

$finish = fn (array $after, string $sewing): array => [
    'inline_qc' => $stage('End-of-line quality check', 'quality', $after, ['rework_to' => $sewing]),
    'pressing' => $stage('Pressing and finishing', 'finishing', ['inline_qc']),
    'final_qc' => $stage('Final quality check', 'quality', ['pressing'], ['rework_to' => 'pressing']),
    'packing' => $stage('Packing', 'packing', ['final_qc']),
];

$knitTop = fn (string $label, array $parts): array => [
    'label' => $label,
    'stages' => [
        'knitting' => $stage('Knitting', 'processing', [], $optional),
        'dyeing' => $stage('Dyeing', 'processing', ['knitting'], $optional),
        'cutting' => $stage('Cutting', 'cutting', ['dyeing']),
        'printing' => $stage('Printing or embroidery', 'processing', ['cutting'], $optional),
        ...$parts,
        'assembly' => $stage('Body assembly', 'sewing', ['printing', ...array_keys($parts)]),
        ...$finish(['assembly'], 'assembly'),
    ],
];

$bottom = fn (string $label, array $after = []): array => [
    'label' => $label,
    'stages' => [
        'cutting' => $stage('Cutting', 'cutting'),
        'front_prep' => $stage('Front and pockets', 'sub_assembly', ['cutting']),
        'back_prep' => $stage('Back and yoke', 'sub_assembly', ['cutting']),
        'assembly' => $stage('Leg assembly and waistband', 'sewing', ['front_prep', 'back_prep']),
        ...$after,
        ...$finish([array_key_last($after) ?? 'assembly'], 'assembly'),
    ],
];

return [

    'stage_types' => [
        'cutting' => 'Cutting',
        'sub_assembly' => 'Sub-assembly',
        'sewing' => 'Sewing',
        'processing' => 'Processing',
        'quality' => 'Quality',
        'finishing' => 'Finishing',
        'packing' => 'Packing',
    ],

    'defaults' => [
        'woven_shirt' => [
            'label' => 'Woven shirt',
            'stages' => [
                'cutting' => $stage('Cutting', 'cutting'),
                'collar' => $stage('Collar', 'sub_assembly', ['cutting']),
                'cuff' => $stage('Cuff', 'sub_assembly', ['cutting']),
                'sleeve' => $stage('Sleeve', 'sub_assembly', ['cutting']),
                'front' => $stage('Front', 'sub_assembly', ['cutting']),
                'back' => $stage('Back', 'sub_assembly', ['cutting']),
                'assembly' => $stage('Assembly', 'sewing', ['collar', 'cuff', 'sleeve', 'front', 'back']),
                'washing' => $stage('Washing', 'processing', ['assembly'], $optional),
                ...$finish(['washing'], 'assembly'),
            ],
        ],

        'knit_tshirt' => $knitTop('Knit T-shirt', [
            'neck_rib' => $stage('Neck rib', 'sub_assembly', ['cutting']),
        ]),

        'polo' => $knitTop('Polo shirt', [
            'collar' => $stage('Collar', 'sub_assembly', ['cutting']),
            'placket' => $stage('Placket', 'sub_assembly', ['cutting']),
        ]),

        'sweater' => [
            'label' => 'Sweater',
            'stages' => [
                'knitting' => $stage('Panel knitting', 'processing', [], ['outsourceable' => true]),
                'linking' => $stage('Linking', 'sewing', ['knitting']),
                'trimming' => $stage('Trimming and mending', 'sewing', ['linking']),
                'washing' => $stage('Washing', 'processing', ['trimming'], $optional),
                ...$finish(['washing'], 'linking'),
            ],
        ],

        'pants' => $bottom('Pants'),

        'jeans' => $bottom('Jeans', [
            'washing' => $stage('Washing', 'processing', ['assembly'], ['outsourceable' => true]),
        ]),

        'jacket' => [
            'label' => 'Jacket',
            'stages' => [
                'cutting' => $stage('Cutting', 'cutting'),
                'shell' => $stage('Shell', 'sub_assembly', ['cutting']),
                'lining' => $stage('Lining', 'sub_assembly', ['cutting']),
                'padding' => $stage('Padding and quilting', 'sub_assembly', ['cutting'], $optional),
                'assembly' => $stage('Assembly', 'sewing', ['shell', 'lining', 'padding']),
                ...$finish(['assembly'], 'assembly'),
            ],
        ],
    ],

];
