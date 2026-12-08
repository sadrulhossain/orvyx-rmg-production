<?php

use App\Models\Carton;
use App\Models\Inspection;
use App\Models\LineHourOutput;
use App\Models\Order;
use App\Models\StageCount;
use Database\Seeders\RolesSeeder;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->f = orderFixtures();
    actingAsRole('packer', [
        ...productionPermissions(),
        'cartons.view', 'cartons.create', 'cartons.update', 'cartons.delete',
        'deliveries.view', 'deliveries.create', 'deliveries.update', 'deliveries.delete',
        'floor_tracking.view', 'floor_tracking.create', 'floor_tracking.delete', 'floor_tracking.all_lines',
    ]);
    $this->order = plannedOrder($this);
    $this->line = makeLine('PK1', 'packing');
    $this->day = now()->format('Y-m-d');
    $this->putJson("/api/v1/orders/{$this->order}/packing", ['method' => 'solid', 'pieces_per_carton' => 10])->assertOk();

    // 20 red M shirts have passed the final check.
    Order::query()->whereKey($this->order)->update(['status' => 'in_production']);
    foreach (['cutting', 'collar', 'cuff', 'sleeve', 'front', 'back', 'assembly', 'washing', 'inline_qc', 'pressing'] as $key) {
        Order::find($this->order)->stages()->where('key', $key)->update(['enabled' => false]);
    }
    StageCount::create(['order_id' => $this->order, 'stage_key' => 'final_qc', 'work_date' => $this->day, 'hour' => 8, 'quantity_in' => 20, 'quantity_out' => 20]);
});

/** @param  array<string, mixed>  $extra */
function packCartons(object $test, int $count, int $quantity = 10, array $extra = []): mixed
{
    return $test->postJson("/api/v1/orders/{$test->order}/cartons", [
        'line_id' => $test->line->id, 'work_date' => $test->day, 'hour' => 9, 'count' => $count,
        'lines' => [['colour_id' => $test->f['red'], 'size_id' => $test->f['m'], 'quantity' => $quantity]], ...$extra,
    ]);
}

it('protects the packing endpoints', function () {
    actingAsRole('nobody');

    $this->getJson('/api/v1/packing/orders')->assertForbidden();
    $this->getJson("/api/v1/orders/{$this->order}/cartons")->assertForbidden();
    packCartons($this, 1)->assertForbidden();
    $this->postJson("/api/v1/orders/{$this->order}/packed")->assertForbidden();
    $this->postJson("/api/v1/orders/{$this->order}/packing-lists")->assertForbidden();

    auth()->forgetGuards();
    $this->getJson('/api/v1/packing/orders')->assertUnauthorized();
});

it('packs only what has passed and counts it on the packing stage', function () {
    packCartons($this, 3)->assertUnprocessable();
    packCartons($this, 1, 10, ['line_id' => makeLine('L1', 'sewing')->id])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['line_id']]]);
    packCartons($this, 1, 10)->assertCreated()->assertJsonPath('data.cartons.0.follows_rule', true)->assertJsonPath('data.cartons.0.contents', 'Red M x 10');
    packCartons($this, 1, 4)->assertCreated()->assertJsonPath('data.cartons.1.follows_rule', false);
    packCartons($this, 1, 7)->assertUnprocessable();

    expect((int) LineHourOutput::query()->where('line_id', $this->line->id)->value('quantity_out'))->toBe(14);

    // Packing is never typed on the floor screen.
    $this->postJson('/api/v1/floor/counts', [
        'line_id' => $this->line->id, 'order_id' => $this->order, 'stage_key' => 'packing', 'work_date' => $this->day, 'hour' => 9, 'quantity_in' => 1,
    ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['stage_key']]]);

    $this->deleteJson('/api/v1/cartons/'.Carton::where('number', 2)->value('id'))->assertNoContent();
    expect((int) LineHourOutput::query()->where('line_id', $this->line->id)->value('quantity_out'))->toBe(10);
});

it('checks a carton against the size ratio', function () {
    $this->putJson("/api/v1/orders/{$this->order}/packing", [
        'method' => 'size_ratio', 'pieces_per_carton' => 6,
        'size_ratio' => [['size_id' => $this->f['m'], 'quantity' => 2], ['size_id' => $this->f['xl'], 'quantity' => 1]],
    ])->assertOk();
    $lines = [['colour_id' => $this->f['red'], 'size_id' => $this->f['m'], 'quantity' => 4], ['colour_id' => $this->f['red'], 'size_id' => $this->f['xl'], 'quantity' => 2]];

    packCartons($this, 2, 1, ['lines' => $lines])->assertCreated()->assertJsonPath('data.cartons.0.follows_rule', true);
    packCartons($this, 1, 6)->assertCreated()->assertJsonPath('data.cartons.2.follows_rule', false);
});

it('ships packing lists and moves the order to delivered and back', function () {
    packCartons($this, 2)->assertCreated();
    $status = fn () => Order::find($this->order)->status;

    $first = $this->postJson("/api/v1/orders/{$this->order}/packing-lists", ['from' => 1, 'to' => 1])->assertCreated()->json('data.id');
    $this->deleteJson('/api/v1/cartons/'.Carton::where('number', 1)->value('id'))->assertUnprocessable();

    $note = ['delivery_date' => $this->day, 'destination' => 'Chattogram port', 'vehicle' => 'DM-11-2233'];
    $inspection = Inspection::create(['order_id' => $this->order, 'inspection_date' => $this->day, 'lot_quantity' => 20, 'sample_size' => 5, 'accept_limit' => 0, 'status' => 'failed']);
    $this->postJson("/api/v1/packing-lists/{$first}/delivery", $note)->assertUnprocessable();
    $inspection->update(['status' => 'passed']);
    $delivery = $this->postJson("/api/v1/packing-lists/{$first}/delivery", $note)->assertCreated()->json('data.id');
    expect($status())->toBe('in_production');

    $this->postJson("/api/v1/orders/{$this->order}/packed")->assertOk()->assertJsonPath('data.order.status', 'packed');
    packCartons($this, 1, 1)->assertUnprocessable();
    $this->patchJson("/api/v1/orders/{$this->order}/status", ['status' => 'delivered'])->assertUnprocessable();
    $this->patchJson("/api/v1/orders/{$this->order}/status", ['status' => 'in_production'])->assertUnprocessable();
    $this->patchJson("/api/v1/orders/{$this->order}/status", ['status' => 'cancelled'])->assertUnprocessable();

    $second = $this->postJson("/api/v1/orders/{$this->order}/packing-lists")->assertCreated()->json('data.id');
    $this->postJson("/api/v1/packing-lists/{$second}/delivery", $note)->assertCreated();
    expect($status())->toBe('delivered');

    $this->getJson("/api/v1/packing-lists/{$first}")->assertOk()
        ->assertJsonPath('data.number', 'PO-1/PL1')->assertJsonPath('data.delivery.number', 'PO-1/DN1')->assertJsonPath('data.pieces', 10);
    $this->getJson('/api/v1/packing/orders')->assertJsonPath('data.0.shipped', 20);

    $return = ['return_date' => $this->day, 'quantity' => 11, 'reason' => 'Stains'];
    $this->postJson("/api/v1/deliveries/{$delivery}/returns", $return)->assertUnprocessable();
    $id = $this->postJson("/api/v1/deliveries/{$delivery}/returns", [...$return, 'quantity' => 3])->assertCreated()->json('data.id');
    $this->deleteJson("/api/v1/deliveries/{$delivery}")->assertUnprocessable();
    $this->deleteJson("/api/v1/buyer-returns/{$id}")->assertNoContent();
    $this->deleteJson("/api/v1/packing-lists/{$first}")->assertUnprocessable();

    $this->deleteJson("/api/v1/deliveries/{$delivery}")->assertNoContent();
    expect($status())->toBe('packed');
    $this->deleteJson("/api/v1/packing-lists/{$first}")->assertNoContent();
    $this->deleteJson("/api/v1/orders/{$this->order}/packed")->assertOk()->assertJsonPath('data.order.status', 'in_production');
});

it('gives the packing in-charge cartons and dispatch but no removal of deliveries', function () {
    $this->seed(RolesSeeder::class);
    $can = fn (string $role, string $permission) => Role::findByName($role, 'api')->hasPermissionTo($permission);

    expect($can('finishing_packing_incharge', 'cartons.create'))->toBeTrue()
        ->and($can('finishing_packing_incharge', 'deliveries.create'))->toBeTrue()
        ->and($can('finishing_packing_incharge', 'deliveries.delete'))->toBeFalse()
        ->and($can('merchandiser', 'deliveries.update'))->toBeTrue()
        ->and($can('merchandiser', 'cartons.create'))->toBeFalse()
        ->and($can('viewer', 'cartons.view'))->toBeFalse();
});
