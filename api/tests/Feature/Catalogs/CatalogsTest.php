<?php

/** Every stage that feeds $key, directly or not. Fails on a cycle or an unknown stage. */
function upstream(array $stages, string $key, array $path = []): array
{
    expect($path)->not->toContain($key);

    $all = [];

    foreach ($stages[$key]['after'] as $before) {
        expect($stages)->toHaveKey($before);
        $all = [...$all, $before, ...upstream($stages, $before, [...$path, $key])];
    }

    return array_values(array_unique($all));
}

it('keeps every process template a connected network that ends in packing', function () {
    $types = array_keys(config('process_templates.stage_types'));

    foreach (config('process_templates.defaults') as $name => $template) {
        $stages = $template['stages'];

        foreach ($stages as $key => $stage) {
            expect($types)->toContain($stage['type']);
            $before = upstream($stages, $key);

            if (isset($stage['rework_to'])) {
                expect($before)->toContain($stage['rework_to']);
            }
        }

        // Everything feeds the single final stage.
        expect(upstream($stages, 'packing'))->toHaveCount(count($stages) - 1, "{$name} has a dead end");
    }
});

it('ships templates for the demo garments', function () {
    expect(array_keys(config('process_templates.defaults')))
        ->toBe(['woven_shirt', 'knit_tshirt', 'polo', 'sweater', 'pants', 'jeans', 'jacket']);
});

it('keeps status flows closed over their own states', function () {
    foreach (config('statuses') as $flow) {
        $states = array_keys($flow['states']);
        expect($states)->toContain($flow['initial']);

        foreach ($flow['states'] as $state) {
            expect(array_diff($state['next'], $states))->toBe([]);
        }
    }
});

it('gives every defect code a known severity', function () {
    $severities = array_keys(config('defect_codes.severities'));

    foreach (config('defect_codes.defaults') as $code) {
        expect($severities)->toContain($code['severity']);
    }
});
