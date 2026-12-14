<?php

use App\Models\Batch;
use App\Models\Material;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->f = orderFixtures();
    actingAsRole('planner', orderPermissions());
    // 30 red M + 13 red XL + 7 blue XL = 50 shirts, 20 of them XL.
    $this->order = makeOrder($this, $this->f, [[$this->f['red'], $this->f['m'], 30], [$this->f['red'], $this->f['xl'], 13], [$this->f['blue'], $this->f['xl'], 7]]);
    $this->patchJson("/api/v1/orders/{$this->order}/status", ['status' => 'confirmed'])->assertOk();
    $this->dates = ['batch_size' => 12, 'material_need_by' => '2026-12-15', 'cutting_start' => '2026-12-20'];
});

it('computes requirements with wastage and cuts batches by colour', function () {
    $response = $this->putJson("/api/v1/orders/{$this->order}/plan", $this->dates)->assertOk()
        ->assertJsonPath('data.status', 'planned')
        // Red 43 pieces in 4 batches, blue 7 in 1.
        ->assertJsonPath('data.batches', 5);

    $materials = collect($response->json('data.materials'))->keyBy('code');
    expect($materials['FAB']['required_quantity'])->toBe('78.0000') // 50 x 1.5 x 1.04
        ->and($materials['BTN']['required_quantity'])->toBe('20.0000')
        ->and(Batch::orderBy('number')->pluck('quantity')->all())->toBe([12, 12, 12, 7, 7]);

    $this->getJson("/api/v1/orders/{$this->order}/batches")->assertOk()->assertJsonPath('meta.total', 5)->assertJsonPath('data.0.size', null);

    // Planning again rebuilds, never duplicates.
    $this->putJson("/api/v1/orders/{$this->order}/plan", [...$this->dates, 'batch_size' => 50])->assertOk()->assertJsonPath('data.batches', 2);
});

it('rejects key dates out of order or after delivery', function () {
    $this->putJson("/api/v1/orders/{$this->order}/plan", [...$this->dates, 'cutting_start' => '2026-12-10'])->assertUnprocessable();
    $this->putJson("/api/v1/orders/{$this->order}/plan", [...$this->dates, 'finishing_start' => '2027-04-01'])->assertUnprocessable();
});

it('tracks receipts and lists the shortage until it is covered', function () {
    $this->putJson("/api/v1/orders/{$this->order}/plan", $this->dates)->assertOk();
    $receive = fn (int $material, string $quantity) => $this->postJson("/api/v1/orders/{$this->order}/receipts", ['material_id' => $material, 'quantity' => $quantity, 'received_on' => now()->format('Y-m-d')]);

    $this->getJson('/api/v1/shortages')->assertOk()->assertJsonPath('meta.total', 2);

    $receive($this->f['button'], '25')->assertCreated();
    $id = $receive($this->f['fabric'], '50.5')->assertCreated()->json('data.receipts.0.id');

    $this->getJson('/api/v1/shortages?search=fab')->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.shortage_quantity', '27.5000')
        ->assertJsonPath('data.0.order_number', 'PO-1');

    $receive($this->f['fabric'], '27.5')->assertCreated();
    $this->getJson('/api/v1/shortages')->assertJsonPath('meta.total', 0);

    $this->deleteJson("/api/v1/receipts/{$id}")->assertNoContent();
    $this->getJson('/api/v1/shortages')->assertJsonPath('meta.total', 1);
});

it('accepts only materials on the order', function () {
    $fabric = Material::findOrFail($this->f['fabric']);
    $other = Material::create([...$fabric->only(['unit_id', 'material_category_id']), 'code' => 'ZIP', 'name' => 'Zip']);

    $this->postJson("/api/v1/orders/{$this->order}/receipts", ['material_id' => $other->id, 'quantity' => 1, 'received_on' => now()->format('Y-m-d')])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['material_id']]]);
});

it('keeps the receipts of a finished order and the material they name', function () {
    actingAsRole('planner', [...orderPermissions(), 'materials.delete']);
    $id = $this->postJson("/api/v1/orders/{$this->order}/receipts", ['material_id' => $this->f['fabric'], 'quantity' => 5, 'received_on' => now()->format('Y-m-d')])
        ->assertCreated()->json('data.receipts.0.id');

    DB::table('order_bom_lines')->delete();
    DB::table('style_bom_lines')->delete();
    $this->deleteJson("/api/v1/materials/{$this->f['fabric']}")->assertUnprocessable();

    $this->patchJson("/api/v1/orders/{$this->order}/status", ['status' => 'cancelled'])->assertOk();
    $this->deleteJson("/api/v1/receipts/{$id}")->assertUnprocessable();
});
