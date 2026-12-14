<?php

use App\Models\LinePlan;
use App\Models\LinePlanOperation;
use App\Models\Machine;
use App\Models\Operation;
use App\Models\Operator;
use App\Support\Settings;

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

it('works out takt, station cycles, bottleneck and balance efficiency', function () {
    $this->postJson('/api/v1/line-plans', $this->body)->assertCreated();
    $plan = LinePlan::query()->firstOrFail();

    // 30 an hour at 60% (the body): takt 2 min; join 8 SMV on 7 operators, press 1 SMV on 1.
    $this->getJson("/api/v1/line-plans/{$plan->id}/balance")->assertOk()
        ->assertJsonPath('data.takt_time', '2.000')
        ->assertJsonPath('data.stations.0.operators', 7)
        ->assertJsonPath('data.stations.0.cycle_time', '1.905')
        ->assertJsonPath('data.stations.1.cycle_time', '1.667')
        ->assertJsonPath('data.stations.0.over_takt', false)
        ->assertJsonPath('data.bottleneck', 1)
        ->assertJsonPath('data.balance_efficiency', '98.44')
        ->assertJsonPath('data.suggestion', null);
});

it('flags a station over takt and moves operations between stations', function () {
    $this->postJson('/api/v1/line-plans', [...$this->body, 'efficiency_percent' => '40'])->assertCreated();
    $plan = LinePlan::query()->firstOrFail();
    $ops = $plan->operations()->orderBy('sequence')->pluck('id');

    $this->patchJson("/api/v1/line-plans/{$plan->id}/stations", ['moves' => [['operation_id' => $ops[1], 'station_no' => 1]]])->assertOk()
        ->assertJsonCount(1, 'data.stations')
        ->assertJsonPath('data.stations.0.work_content', '9.000')
        ->assertJsonPath('data.balance_efficiency', '100.00');

    $this->patchJson("/api/v1/line-plans/{$plan->id}/stations", ['moves' => [['operation_id' => 999999, 'station_no' => 1]]])->assertUnprocessable();
});

it('suggests the move of a boundary operation that lifts balance efficiency', function () {
    $this->postJson('/api/v1/line-plans', $this->body)->assertCreated();
    $plan = LinePlan::query()->firstOrFail();
    $plan->operations()->get()->each->delete();

    foreach ([[1, 'Cut', '2', 1, 1], [2, 'Sew', '1', 1, 2], [3, 'Stitch', '5', 1, 2], [4, 'Press', '2', 2, 3]] as [$seq, $name, $smv, $operators, $station]) {
        LinePlanOperation::create(['line_plan_id' => $plan->id, 'sequence' => $seq, 'name' => $name, 'smv' => $smv, 'operators_required' => $operators, 'station_no' => $station]);
    }

    $this->getJson("/api/v1/line-plans/{$plan->id}/balance")->assertOk()
        ->assertJsonPath('data.bottleneck', 2)
        ->assertJsonPath('data.balance_efficiency', '66.67')
        ->assertJsonPath('data.suggestion.name', 'Stitch')
        ->assertJsonPath('data.suggestion.to_station', 3)
        ->assertJsonPath('data.suggestion.efficiency_after', '85.71');
});

it('keeps an operator skill matrix and refuses an unknown level', function () {
    $a = $this->postJson('/api/v1/line-plans', $this->body)->assertCreated()->json('data');
    $join = $a['layout']['operations'][0]['id'];
    $hand = $a['layout']['operations'][1]['id'];
    $operator = Operator::create(['code' => 'OP1', 'name' => 'Rina', 'pin_hash' => 'x']);
    $this->postJson("/api/v1/line-plans/{$a['id']}/operations/{$hand}/operators", ['operator_id' => $operator->id])->assertCreated();

    $this->putJson("/api/v1/line-plans/{$a['id']}/skills", ['operator_id' => $operator->id, 'line_plan_operation_id' => $hand, 'level' => 3])->assertOk()
        ->assertJsonPath('data.operators.0.skills.'.$hand, 3)
        ->assertJsonPath('data.operators.0.skills.'.$join, null);
    $this->putJson("/api/v1/line-plans/{$a['id']}/skills", ['operator_id' => $operator->id, 'line_plan_operation_id' => $hand, 'level' => 9])->assertUnprocessable();
    $this->putJson("/api/v1/line-plans/{$a['id']}/skills", ['operator_id' => $operator->id, 'line_plan_operation_id' => $hand, 'level' => null])->assertOk()
        ->assertJsonPath('data.operators.0.skills.'.$hand, null);
});

it('protects the balancing endpoints', function () {
    $id = $this->postJson('/api/v1/line-plans', $this->body)->assertCreated()->json('data.id');
    actingAsRole('nobody');
    $this->getJson("/api/v1/line-plans/{$id}/balance")->assertForbidden();
    $this->patchJson("/api/v1/line-plans/{$id}/stations", [])->assertForbidden();
    $this->getJson("/api/v1/line-plans/{$id}/skills")->assertForbidden();
    $this->putJson("/api/v1/line-plans/{$id}/skills", [])->assertForbidden();
});
