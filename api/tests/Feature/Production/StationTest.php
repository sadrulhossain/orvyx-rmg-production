<?php

use App\Models\Carton;
use App\Models\Colour;
use App\Models\LineStaff;
use App\Models\Order;
use App\Models\StageCount;
use App\Models\User;

beforeEach(function () {
    $this->f = orderFixtures();
    actingAsRole('finisher', stationPermissions());
    $this->day = now()->format('Y-m-d');
    $this->order = plannedOrder($this);
    onlyStages($this->order, ['thread_cutting', 'thread_qc', 'packing']);
});

/** @return list<string> */
function stationPermissions(): array
{
    return [
        ...productionPermissions(), 'stations.view', 'stations.record', 'stations.assign', 'floor_tracking.view', 'floor_tracking.all_lines',
        'cartons.view', 'cartons.create', 'reports.view',
    ];
}

/** @param  list<string>  $keys */
function onlyStages(int $order, array $keys): void
{
    Order::findOrFail($order)->stages()->whereNotIn('key', $keys)->update(['enabled' => false]);
}

function enterStation(object $test, int $in, int $out): mixed
{
    return $test->putJson('/api/v1/stations/thread_cutting/counts', ['order_id' => $test->order, 'work_date' => $test->day, 'in' => $in, 'out' => $out]);
}

function ledger(object $test, string $stage): array
{
    return collect($test->getJson("/api/v1/orders/{$test->order}/progress")->json('data'))->firstWhere('key', $stage);
}

it('requires authentication and permission', function () {
    actingAsRole('nobody');
    $this->getJson('/api/v1/stations')->assertForbidden();
    enterStation($this, 1, 1)->assertForbidden();
    $this->postJson('/api/v1/stations/thread_qc/checks', [])->assertForbidden();

    auth()->forgetGuards();
    $this->getJson('/api/v1/stations')->assertUnauthorized();
});

it('keeps one figure per station, order and day', function () {
    enterStation($this, 30, 20)->assertNoContent();
    enterStation($this, 30, 30)->assertNoContent();
    enterStation($this, 5, 30)->assertUnprocessable();

    expect(StageCount::query()->count())->toBe(1)->and(ledger($this, 'thread_cutting'))->toMatchArray(['in' => 30, 'out' => 30]);
    $this->getJson("/api/v1/stations/thread_cutting/orders/{$this->order}")->assertOk()->assertJsonPath('data.days.0.out', 30);
});

it('balances every check and lets recovered pieces join the good ones', function () {
    enterStation($this, 30, 30)->assertNoContent();
    $check = ['order_id' => $this->order, 'work_date' => $this->day, 'checked' => 30, 'defects' => [['process' => 'thread_cutting', 'quantity' => 4]]];

    // No more can be checked than the station passed.
    $this->postJson('/api/v1/stations/thread_qc/checks', [...$check, 'checked' => 31])->assertUnprocessable();
    $this->postJson('/api/v1/stations/thread_qc/checks', [...$check, 'checked' => 3])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['checked']]]);
    $this->postJson('/api/v1/stations/thread_qc/checks', [...$check, 'defects' => [['process' => 'packing', 'quantity' => 1]]])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['defects.0.process']]]);
    $id = $this->postJson('/api/v1/stations/thread_qc/checks', $check)->assertCreated()->json('data.id');

    $row = $this->getJson("/api/v1/stations/thread_qc/orders/{$this->order}")->assertOk()->assertJsonPath('data.checks.0.good', 26)->json('data.checks.0');
    expect($row['good'] + $row['defective'])->toBe($row['checked'])->and($row['defects'][0]['open'])->toBe(4);

    $defect = $row['defects'][0]['id'];
    $this->postJson("/api/v1/qc-defects/{$defect}/outcomes", ['work_date' => $this->day, 'reworked' => 5])->assertUnprocessable();
    $this->postJson("/api/v1/qc-defects/{$defect}/outcomes", [
        'work_date' => $this->day, 'reworked' => 1, 'recovered' => 1, 'scrapped' => 1,
        'parts' => [['part' => 'Sleeve', 'process' => 'thread_cutting', 'quantity' => 1]],
    ])->assertNoContent();

    $d = $this->getJson("/api/v1/stations/thread_qc/orders/{$this->order}")->json('data.checks.0.defects.0');
    expect($d['reworked'] + $d['recovered'] + $d['scrapped'] + $d['open'])->toBe($d['quantity'])
        ->and($d['open'])->toBe(1)->and($d['parts'])->toBe(['1 x Sleeve (Thread cutting)'])
        // 26 good, one reworked and one recovered; one scrapped, one still open.
        ->and(ledger($this, 'thread_qc'))->toMatchArray(['in' => 30, 'out' => 28, 'rejected' => 1, 'reworked' => 1, 'wip' => 1]);

    $report = fn (string $name) => $this->getJson("/api/v1/reports/{$name}")->assertOk()->json('data.rows');
    expect($report('rework')[0])->toBe(['', 'QC after thread cutting', 'PO-1', 30, 4, 1, 1, 1, 1])
        ->and(collect($report('stations'))->firstWhere(1, 'Check after thread cutting'))->toBe(['PO-1', 'Check after thread cutting', 30, 28, 1, 1]);

    $this->deleteJson("/api/v1/qc-checks/{$id}")->assertNoContent();
    expect(ledger($this, 'thread_qc'))->toMatchArray(['in' => 0, 'out' => 0, 'rejected' => 0]);
});

it('takes entries of a station only from its user', function () {
    $owner = User::factory()->create();
    $this->putJson('/api/v1/stations/thread_cutting/user', ['user_id' => $owner->id])->assertNoContent();
    $other = actingAsRole('other', ['stations.view', 'stations.record', 'floor_tracking.create']);

    enterStation($this, 1, 1)->assertForbidden();
    // The floor screen does not get around it.
    $line = makeLine('F1', 'finishing');
    LineStaff::create(['line_id' => $line->id, 'user_id' => $other->id]);
    $this->postJson('/api/v1/floor/counts', [
        'line_id' => $line->id, 'order_id' => $this->order, 'stage_key' => 'thread_cutting', 'work_date' => $this->day, 'hour' => 9, 'quantity_in' => 1,
    ])->assertForbidden()->assertJsonPath('error.message', 'Another user records this station.');
});

it('packs one batch of each colour: 4 colours give 48 pieces', function () {
    $colours = array_map(fn (int $i) => Colour::create(['code' => "C{$i}", 'name' => "Colour {$i}"])->id, range(1, 4));
    $order = makeOrder($this, $this->f, [[$this->f['red'], $this->f['m'], 1]], 'PO-4');
    $this->putJson("/api/v1/orders/{$order}/split", [
        'quantity' => 480, 'colours' => array_map(fn (int $c) => ['colour_id' => $c], $colours),
        'size_ratio' => [['size_id' => $this->f['m'], 'pieces' => 7], ['size_id' => $this->f['xl'], 'pieces' => 5]],
    ])->assertOk();
    $this->patchJson("/api/v1/orders/{$order}/status", ['status' => 'confirmed'])->assertOk();
    $this->putJson("/api/v1/orders/{$order}/plan", ['batch_size' => 12, 'material_need_by' => '2026-12-15', 'cutting_start' => '2026-12-20'])->assertOk();
    onlyStages($order, ['ironing', 'packing']);
    $this->putJson('/api/v1/stations/ironing/counts', ['order_id' => $order, 'work_date' => $this->day, 'in' => 96, 'out' => 96])->assertNoContent();
    $this->putJson("/api/v1/orders/{$order}/packing", ['method' => 'batches', 'pieces_per_carton' => 48])->assertOk();

    $carton = ['line_id' => makeLine('PK1', 'packing')->id, 'work_date' => $this->day, 'hour' => 9, 'count' => 1, 'batches' => true, 'weight_kg' => '12.5', 'dimensions' => '60x40x30 cm'];
    $this->postJson("/api/v1/orders/{$order}/cartons", $carton)->assertCreated()
        ->assertJsonPath('data.cartons.0.pieces', 48)->assertJsonPath('data.cartons.0.follows_rule', true)
        ->assertJsonCount(4, 'data.cartons.0.rows')->assertJsonPath('data.cartons.0.rows.0.pieces', 12);
    // Only 96 pieces have been ironed.
    $this->postJson("/api/v1/orders/{$order}/cartons", [...$carton, 'count' => 2])->assertUnprocessable();
    expect(Carton::query()->count())->toBe(1);
});
