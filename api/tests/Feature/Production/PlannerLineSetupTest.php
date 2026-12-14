<?php

use App\Models\Line;
use App\Models\Machine;
use App\Services\LineSetup;
use App\Support\Settings;

beforeEach(function () {
    $this->f = orderFixtures();
    actingAsRole('planner_t', [...productionPermissions(), 'line_plans.view', 'line_plans.create', 'line_plans.update', 'line_plans.delete']);
    $this->lines = array_map(fn (int $i) => makeLine("L{$i}", 'sewing', 10), range(1, 6));
    foreach (range(1, 6) as $i) {
        Machine::create(['code' => "A{$i}", 'name' => "A{$i}", 'machine_type' => 'Machine A']);
    }
    Machine::create(['code' => 'B1', 'name' => 'B1', 'machine_type' => 'Machine B']);
});

function confirmedOrder(object $test, int $quantity, string $number): int
{
    $id = makeOrder($test, $test->f, [[$test->f['red'], $test->f['m'], $quantity]], $number);
    $test->patchJson("/api/v1/orders/{$id}/status", ['status' => 'confirmed'])->assertOk();

    return $id;
}

function setupBody(Line $line, array $processes, string $from = '2026-12-20', string $to = '2027-01-03'): array
{
    return ['line_id' => $line->id, 'start_date' => $from, 'end_date' => $to, 'processes' => $processes];
}

it('protects the planner line setup endpoints', function () {
    $order = confirmedOrder($this, 100, 'PO-A');
    actingAsRole('nobody');
    $this->getJson("/api/v1/orders/{$order}/line-setup")->assertForbidden();
    $this->putJson("/api/v1/orders/{$order}/line-setup", [])->assertForbidden();
    $this->getJson('/api/v1/floor-model')->assertForbidden();
    $this->getJson('/api/v1/garment-processes?garment_type=woven_shirt')->assertForbidden();
});

it('lists the processes of the full-sleeve shirt and keeps the planner own list', function () {
    $list = $this->getJson('/api/v1/garment-processes?garment_type=woven_shirt')->assertOk()->json('data');

    expect($list)->toHaveCount(11)
        ->and($list[0]['process_key'])->toBe('hem')
        ->and(collect($list)->where('complicated', true))->toHaveCount(6);

    $this->putJson('/api/v1/garment-processes', ['garment_type' => 'woven_shirt', 'processes' => [
        ['process_key' => 'cuff', 'name' => 'Cuff', 'delicate' => true], ['process_key' => 'hem', 'name' => 'Hem'],
    ]])->assertOk()->assertJsonPath('data.0.process_key', 'cuff')->assertJsonPath('data.0.delicate', true)->assertJsonCount(2, 'data');
});

it('shows the machine capacity of the floor', function () {
    $this->getJson('/api/v1/floor-model')->assertOk()
        ->assertJsonPath('data.capacity_by_area', 1000)
        ->assertJsonPath('data.capacity_by_lines', 1000)
        ->assertJsonPath('data.lines', 25);

    Settings::set(['floor_area_sqft' => 10000]);
    $this->getJson('/api/v1/floor-model')->assertJsonPath('data.capacity_by_area', 400);
});

it('calculates the target per hour per line, unrounded and rounded up, and lets the planner override it', function () {
    $order = confirmedOrder($this, 50000, 'PO-T');

    $this->putJson("/api/v1/orders/{$order}/line-setup", setupBody($this->lines[0], [['process_key' => 'cuff', 'operators' => 2, 'machines' => [['machine_type' => 'Machine B', 'quantity' => 1]]]]))->assertOk();

    foreach (array_slice($this->lines, 1, 4) as $line) {
        $this->putJson("/api/v1/orders/{$order}/line-setup", setupBody($line, [['process_key' => 'cuff', 'operators' => 2]]))->assertOk();
    }

    $response = $this->getJson("/api/v1/orders/{$order}/line-setup")->assertOk()
        ->assertJsonPath('data.target.days', 15)
        ->assertJsonPath('data.target.lines', 5)
        ->assertJsonPath('data.target.unrounded', '83.33')
        ->assertJsonPath('data.target.rounded', 84)
        ->assertJsonPath('data.setups.0.target_per_hour', 84);

    $setup = $response->json('data.setups.1');
    $this->putJson("/api/v1/orders/{$order}/line-setup", [...setupBody(Line::find($setup['line_id']), [['process_key' => 'cuff', 'operators' => 2]]), 'target_override' => 90])->assertOk()
        ->assertJsonPath('data.setups.1.target_per_hour', 90);
});

it('refuses more machines than are free on the dates, and a line on two orders at once', function () {
    $one = confirmedOrder($this, 1000, 'PO-1');
    $two = confirmedOrder($this, 1000, 'PO-2');
    $machines = fn (int $n) => [['process_key' => 'back', 'operators' => 1, 'machines' => [['machine_type' => 'Machine A', 'quantity' => $n]]]];

    $this->putJson("/api/v1/orders/{$one}/line-setup", setupBody($this->lines[0], $machines(4)))->assertOk();

    // 6 machines A in the pool, 4 held by the first order on these dates.
    $this->putJson("/api/v1/orders/{$two}/line-setup", setupBody($this->lines[1], $machines(3)))->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['processes']]]);
    $this->putJson("/api/v1/orders/{$two}/line-setup", setupBody($this->lines[1], $machines(2)))->assertOk();
    // The same line on the same days is taken.
    $this->putJson("/api/v1/orders/{$two}/line-setup", setupBody($this->lines[0], $machines(1)))->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['line_id']]]);
    // Other days are free again.
    $this->putJson("/api/v1/orders/{$two}/line-setup", setupBody($this->lines[2], $machines(5), '2027-02-01', '2027-02-10'))->assertOk();

    $free = $this->getJson("/api/v1/orders/{$two}/line-setup/available-lines?start=2026-12-20&end=2027-01-03")->assertOk()->json('data');
    expect(collect($free)->pluck('code')->all())->not->toContain('L1');
});

it('refuses a line with more machines than its capacity', function () {
    $order = confirmedOrder($this, 1000, 'PO-C');
    $this->lines[0]->update(['machine_capacity' => 3]);

    $this->putJson("/api/v1/orders/{$order}/line-setup", setupBody($this->lines[0], [['process_key' => 'cuff', 'machines' => [['machine_type' => 'Machine A', 'quantity' => 4]]]]))
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['processes']]]);
    $this->putJson("/api/v1/orders/{$order}/line-setup", setupBody($this->lines[0], [['process_key' => 'cuff', 'machines' => [['machine_type' => 'Machine A', 'quantity' => 3]]]]))->assertOk();
    $this->putJson("/api/v1/orders/{$order}/line-setup", setupBody($this->lines[0], [['process_key' => 'nonsense']]))->assertUnprocessable();
});

it('copies a template into an order so that later changes never reach it', function () {
    $one = confirmedOrder($this, 1000, 'PO-1');
    $two = confirmedOrder($this, 1000, 'PO-2');

    $setup = $this->putJson("/api/v1/orders/{$one}/line-setup", setupBody($this->lines[0], [
        ['process_key' => 'cuff', 'operators' => 2, 'machines' => [['machine_type' => 'Machine A', 'quantity' => 2]]],
        ['process_key' => 'back', 'operators' => 3, 'machines' => [['machine_type' => 'Machine A', 'quantity' => 2], ['machine_type' => 'Machine B', 'quantity' => 1]]],
    ], '2027-02-01', '2027-02-10'))->assertOk()->json('data.setups.0.id');

    $template = $this->postJson("/api/v1/line-setups/{$setup}/template", ['name' => 'Full sleeve'])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/line-setups/{$setup}/template", ['name' => 'Full sleeve'])->assertUnprocessable();

    $this->putJson("/api/v1/orders/{$two}/line-setup", ['line_id' => $this->lines[1]->id, 'start_date' => '2027-03-01', 'end_date' => '2027-03-10', 'template_id' => $template])->assertOk()
        ->assertJsonPath('data.setups.0.processes.1.machines.1.machine_type', 'Machine B')
        ->assertJsonPath('data.setups.0.machines', 5);

    // Changing the first order's setup, then deleting the template, leaves the copy alone.
    $this->putJson("/api/v1/orders/{$one}/line-setup", [...setupBody($this->lines[0], [['process_key' => 'cuff', 'operators' => 9]], '2027-02-01', '2027-02-10'), 'effective_from' => '2027-02-03', 'reason' => 'Lagging cuff'])->assertOk();
    $this->deleteJson("/api/v1/line-setup-templates/{$template}")->assertNoContent();
    $this->getJson("/api/v1/orders/{$two}/line-setup")->assertJsonPath('data.setups.0.processes.1.operators', 3);
});

it('keeps a dated history of changes to a line allocation', function () {
    $order = confirmedOrder($this, 1000, 'PO-M');
    $body = fn (int $machines) => setupBody($this->lines[0], [['process_key' => 'cuff', 'machines' => [['machine_type' => 'Machine A', 'quantity' => $machines]]]]);

    $this->putJson("/api/v1/orders/{$order}/line-setup", $body(2))->assertOk()->assertJsonCount(0, 'data.setups.0.moves');
    // The same allocation again is not a move.
    $this->putJson("/api/v1/orders/{$order}/line-setup", $body(2))->assertOk()->assertJsonCount(0, 'data.setups.0.moves');
    // A change needs a date and a reason.
    $this->putJson("/api/v1/orders/{$order}/line-setup", $body(4))->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['reason']]]);

    $this->putJson("/api/v1/orders/{$order}/line-setup", [...$body(4), 'effective_from' => '2026-12-25', 'reason' => 'Lagging cuff'])->assertOk()
        ->assertJsonCount(1, 'data.setups.0.moves')
        ->assertJsonPath('data.setups.0.moves.0.reason', 'Lagging cuff')
        ->assertJsonPath('data.setups.0.moves.0.before.0.machines.0.quantity', 2)
        ->assertJsonPath('data.setups.0.moves.0.after.0.machines.0.quantity', 4);
});

it('calculates nothing from standard minutes while the setting is off', function () {
    Settings::set(['calculated_line_setup' => false]);

    expect(LineSetup::support(40))->toBe(['helpers' => 0, 'quality_checkers' => 0, 'supervisors' => 0]);
    expect(app(LineSetup::class)->check($this->f['style']->id, 'assembly', 30, '60', '2026-12-20', '2026-12-24'))->toMatchArray(['enough' => false, 'calculated' => false]);
});
