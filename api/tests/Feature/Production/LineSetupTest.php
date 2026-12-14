<?php

use App\Models\Machine;
use App\Models\Operation;
use App\Models\Operator;
use App\Models\Order;
use App\Services\LineSetup;
use App\Support\Settings;
use Database\Seeders\LinePlanModuleSeeder;

beforeEach(function () {
    Settings::set(['calculated_line_setup' => true]);
    $this->f = orderFixtures();
    actingAsRole('planner_t', [...productionPermissions(), 'line_plans.view', 'line_plans.create', 'line_plans.update', 'line_plans.delete']);
    $this->order = plannedOrder($this);
    $this->line = makeLine('L1', 'sewing', 10);
    $join = Operation::create(['code' => 'JOIN', 'name' => 'Join', 'stage_type' => 'sewing', 'machine_type' => 'lockstitch', 'smv' => '8']);
    $press = Operation::create(['code' => 'PRESS', 'name' => 'Press', 'stage_type' => 'sewing', 'smv' => '1']);
    $this->putJson("/api/v1/styles/{$this->f['style']->id}/operations", ['lines' => [
        ['operation_id' => $join->id, 'stage_key' => 'assembly'], ['operation_id' => $press->id, 'stage_key' => 'assembly'],
    ]])->assertOk();
    foreach (['M1', 'M2', 'M3', 'M4'] as $code) {
        Machine::create(['code' => $code, 'name' => $code, 'machine_type' => 'lockstitch', 'tag_number' => "T-{$code}"]);
    }
    $this->body = ['order_id' => $this->order, 'line_id' => $this->line->id, 'stage_key' => 'assembly', 'hourly_target' => 30, 'start_date' => '2026-12-20', 'end_date' => '2026-12-24'];
});

it('works out machines as ceil(smv x target / (60 x efficiency))', function () {
    expect(LineSetup::required('8.000', 30, '60'))->toBe(7)   // 240 / 36 = 6.67
        ->and(LineSetup::required('1.000', 30, '60'))->toBe(1)
        ->and(LineSetup::required('0.000', 30, '60'))->toBe(0)
        ->and(LineSetup::required('6.000', 30, '50'))->toBe(6); // exact, no rounding up
});

it('protects the line setup endpoints', function () {
    actingAsRole('nobody');
    $this->getJson('/api/v1/line-plans')->assertForbidden();
    $this->postJson('/api/v1/line-plans', [])->assertForbidden();
    $this->getJson('/api/v1/line-plans/check')->assertForbidden();
    auth()->forgetGuards();
    $this->getJson('/api/v1/line-plans')->assertUnauthorized();
});

it('sets an order up from the style breakdown, with its own copy of the operations', function () {
    $id = $this->postJson('/api/v1/line-plans', $this->body)->assertCreated()
        ->assertJsonPath('data.layout.operations.0.machines_required', 7)
        ->assertJsonPath('data.layout.operations.1.machines_required', 0)
        ->assertJsonPath('data.layout.operations.1.operators_required', 1)
        ->assertJsonPath('data.layout.operators_required', 8)
        ->assertJsonPath('data.layout.support.helpers', 2)
        ->assertJsonPath('data.layout.support.supervisors', 1)->json('data.id');

    $this->postJson('/api/v1/line-plans', $this->body)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['line_id']]]);
    $this->postJson('/api/v1/line-plans', [...$this->body, 'line_id' => makeLine('CT1', 'cutting', 4)->id])->assertUnprocessable();

    // Changing the master operation does not move a running order.
    Operation::where('code', 'JOIN')->update(['name' => 'Renamed']);
    $this->getJson("/api/v1/line-plans/{$id}")->assertOk()->assertJsonPath('data.layout.operations.0.name', 'Join');

    $this->patchJson("/api/v1/line-plans/{$id}", ['hourly_target' => 60])->assertOk()->assertJsonPath('data.layout.operations.0.machines_required', 14);
    $this->patchJson("/api/v1/line-plans/{$id}", ['end_date' => '2026-12-01'])->assertUnprocessable();
});

it('assigns pool machines of the right type and refuses a clash on the same days', function () {
    $a = $this->postJson('/api/v1/line-plans', $this->body)->json('data');
    $op = $a['layout']['operations'][0]['id'];
    $hand = $a['layout']['operations'][1]['id'];
    $m1 = Machine::where('code', 'M1')->first();

    $this->postJson("/api/v1/line-plans/{$a['id']}/operations/{$op}/machines", ['machine_id' => $m1->id])->assertCreated()
        ->assertJsonPath('data.layout.machines_assigned', 1);
    $this->postJson("/api/v1/line-plans/{$a['id']}/operations/{$hand}/machines", ['machine_id' => Machine::where('code', 'M2')->first()->id])->assertUnprocessable();

    // A second order on the same line and days cannot take the same machine.
    $second = makeOrder($this, $this->f, [[$this->f['red'], $this->f['m'], 5]], 'PO-2');
    $this->patchJson("/api/v1/orders/{$second}/status", ['status' => 'confirmed'])->assertOk();
    $this->putJson("/api/v1/orders/{$second}/plan", ['batch_size' => 12, 'material_need_by' => '2026-12-15', 'cutting_start' => '2026-12-20'])->assertOk();
    $b = $this->postJson('/api/v1/line-plans', [...$this->body, 'order_id' => $second])->assertCreated()->json('data');
    $opB = $b['layout']['operations'][0]['id'];

    $this->postJson("/api/v1/line-plans/{$b['id']}/operations/{$opB}/machines", ['machine_id' => $m1->id])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['machine_id']]]);
    $this->getJson("/api/v1/line-plans/{$b['id']}/operations/{$opB}/free")->assertOk()->assertJsonCount(3, 'data.machines');

    // Other days are free.
    $this->postJson("/api/v1/line-plans/{$b['id']}/operations/{$opB}/machines", ['machine_id' => $m1->id, 'start_date' => '2026-12-25', 'end_date' => '2026-12-26'])->assertCreated();

    // Not available machines are refused; removing frees the machine.
    Machine::where('code', 'M3')->update(['status' => 'maintenance']);
    $this->postJson("/api/v1/line-plans/{$a['id']}/operations/{$op}/machines", ['machine_id' => Machine::where('code', 'M3')->first()->id])->assertUnprocessable();
    $assignment = $this->getJson("/api/v1/line-plans/{$a['id']}")->json('data.layout.operations.0.machines.0.id');
    $this->deleteJson("/api/v1/line-plans/{$a['id']}/machines/{$assignment}")->assertOk()->assertJsonPath('data.layout.machines_assigned', 0);
});

it('assigns an operator to one order at a time', function () {
    $a = $this->postJson('/api/v1/line-plans', $this->body)->json('data');
    $hand = $a['layout']['operations'][1]['id'];
    $operator = Operator::create(['code' => 'OP1', 'name' => 'Rina', 'pin_hash' => 'x']);

    $this->postJson("/api/v1/line-plans/{$a['id']}/operations/{$hand}/operators", ['operator_id' => $operator->id])->assertCreated()->assertJsonPath('data.layout.operators_assigned', 1);
    // The operation needs only one operator.
    $other = Operator::create(['code' => 'OP2', 'name' => 'Salma', 'pin_hash' => 'x']);
    $this->postJson("/api/v1/line-plans/{$a['id']}/operations/{$hand}/operators", ['operator_id' => $other->id])->assertUnprocessable();
    // The same operator cannot take a second operation on the same days.
    $join = $a['layout']['operations'][0]['id'];
    $this->postJson("/api/v1/line-plans/{$a['id']}/operations/{$join}/operators", ['operator_id' => $operator->id])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['operator_id']]]);
});

it('keeps a setup as a template and reuses it', function () {
    $a = $this->postJson('/api/v1/line-plans', $this->body)->json('data');
    $template = $this->postJson("/api/v1/line-plans/{$a['id']}/template", ['name' => 'Basic shirt'])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/line-plans/{$a['id']}/template", ['name' => 'Basic shirt'])->assertUnprocessable();

    $this->deleteJson("/api/v1/line-plans/{$a['id']}")->assertNoContent();
    $this->postJson('/api/v1/line-plans', ['order_id' => $this->order, 'line_id' => $this->line->id, 'template_id' => $template, 'start_date' => '2026-12-20', 'end_date' => '2026-12-22'])
        ->assertCreated()->assertJsonPath('data.hourly_target', 30)->assertJsonPath('data.layout.operations.0.machines_required', 7);
    $this->getJson('/api/v1/line-plans')->assertOk()->assertJsonCount(1, 'data.templates');
    $this->deleteJson("/api/v1/line-plan-templates/{$template}")->assertNoContent();
});

it('tells a quotation whether the pool has enough machines', function () {
    $query = http_build_query(['style_id' => $this->f['style']->id, 'stage_key' => 'assembly', 'hourly_target' => 30, 'start_date' => '2026-12-20', 'end_date' => '2026-12-24']);

    // 7 lockstitch machines are needed and the pool has 4.
    $this->getJson("/api/v1/line-plans/check?{$query}")->assertOk()
        ->assertJsonPath('data.enough', false)->assertJsonPath('data.machine_types.0.required', 7)->assertJsonPath('data.machine_types.0.short', 3);

    foreach (['M5', 'M6', 'M7'] as $code) {
        Machine::create(['code' => $code, 'name' => $code, 'machine_type' => 'lockstitch']);
    }

    $this->getJson("/api/v1/line-plans/check?{$query}")->assertJsonPath('data.enough', true);
});

it('seeds its menu entry idempotently', function () {
    $this->seed(LinePlanModuleSeeder::class);
    $this->seed(LinePlanModuleSeeder::class);

    expect(DB::table('menus')->where('permission_name', 'line_plans.view')->count())->toBe(1);
});
