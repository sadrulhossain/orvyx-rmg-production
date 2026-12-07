<?php

use App\Models\Order;
use App\Models\Style;
use App\Models\Unit;
use Database\Seeders\OrdersModuleSeeder;
use Database\Seeders\RolesSeeder;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->f = orderFixtures();
});

it('protects styles, orders, plans and shortages', function () {
    foreach (['styles', 'orders', 'shortages', 'catalogs/orders'] as $path) {
        $this->getJson("/api/v1/{$path}")->assertUnauthorized();
    }

    actingAsRole('nobody');
    foreach (['styles', 'orders', 'shortages', 'catalogs/orders'] as $path) {
        $this->getJson("/api/v1/{$path}")->assertForbidden();
    }
    $this->postJson('/api/v1/orders', [])->assertForbidden();
    $this->putJson("/api/v1/styles/{$this->f['style']->id}/bom", ['lines' => []])->assertForbidden();
});

it('saves a bill of materials, taking the material wastage when none is given', function () {
    actingAsRole('merchandiser', orderPermissions());
    $url = "/api/v1/styles/{$this->f['style']->id}/bom";
    $line = ['material_id' => $this->f['fabric'], 'consumption' => 1.25];

    $this->putJson($url, ['lines' => [$line, $line]])->assertUnprocessable();
    $this->putJson($url, ['lines' => [[...$line, 'consumption' => 0]]])->assertUnprocessable();

    $this->putJson($url, ['lines' => [$line]])->assertOk()
        ->assertJsonCount(1, 'data.bom_lines')
        ->assertJsonPath('data.bom_lines.0.consumption', '1.2500')
        ->assertJsonPath('data.bom_lines.0.wastage_percent', '4.00')
        ->assertJsonPath('data.bom_lines.0.unit_code', 'm');
});

it('copies the buyer and the bill of materials into a new order', function () {
    actingAsRole('merchandiser', orderPermissions());

    $order = $this->postJson('/api/v1/orders', [
        'number' => 'po-1', 'style_id' => $this->f['style']->id, 'order_date' => '2026-12-01', 'delivery_date' => '2027-03-01',
        'certification_codes' => ['gots'],
    ])->assertCreated()
        ->assertJsonPath('data.number', 'PO-1')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.buyer_name', 'Acme')
        ->assertJsonPath('data.certification_codes', ['gots'])
        ->assertJsonCount(2, 'data.bom_lines');

    // A later change to the style leaves the order alone.
    $this->putJson("/api/v1/styles/{$this->f['style']->id}/bom", ['lines' => []])->assertOk();
    $this->getJson('/api/v1/orders/'.$order->json('data.id'))->assertJsonCount(2, 'data.bom_lines');
});

it('follows the status flow and freezes quantities once planned', function () {
    actingAsRole('merchandiser', orderPermissions());
    $id = $this->postJson('/api/v1/orders', ['number' => 'PO-1', 'style_id' => $this->f['style']->id, 'order_date' => '2026-12-01', 'delivery_date' => '2027-03-01'])->json('data.id');
    $status = fn (string $to) => $this->patchJson("/api/v1/orders/{$id}/status", ['status' => $to]);
    $lines = ['lines' => [['colour_id' => $this->f['red'], 'size_id' => $this->f['m'], 'quantity' => 10]]];

    $status('confirmed')->assertUnprocessable(); // no quantities yet
    $this->putJson("/api/v1/orders/{$id}/lines", $lines)->assertOk()->assertJsonPath('data.quantity', 10);
    $status('in_production')->assertUnprocessable();
    $status('confirmed')->assertOk()->assertJsonPath('data.status', 'confirmed');
    $status('planned')->assertUnprocessable(); // only the plan does that
    $this->patchJson("/api/v1/orders/{$id}", ['number' => 'PO-2'])->assertUnprocessable();

    $this->putJson("/api/v1/orders/{$id}/plan", ['batch_size' => 12, 'material_need_by' => '2026-12-15', 'cutting_start' => '2026-12-20'])->assertOk();
    $this->putJson("/api/v1/orders/{$id}/lines", $lines)->assertUnprocessable();
    $this->patchJson("/api/v1/orders/{$id}", ['delivery_date' => '2027-03-15'])->assertOk();
    $this->deleteJson("/api/v1/orders/{$id}")->assertUnprocessable();

    $this->deleteJson("/api/v1/orders/{$id}/plan")->assertNoContent();
    expect(Order::find($id)->status)->toBe('confirmed');

    $status('cancelled')->assertOk();
    $this->patchJson("/api/v1/orders/{$id}", ['notes' => 'x'])->assertUnprocessable();
});

it('lets only the closing permission close a delivered order', function () {
    actingAsRole('merchandiser', orderPermissions());
    $id = makeOrder($this, $this->f, [[$this->f['red'], $this->f['m'], 5]]);
    Order::query()->whereKey($id)->update(['status' => 'delivered']);

    $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'closed'])->assertForbidden();

    actingAsRole('gm', ['orders.close']);
    $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'closed'])->assertOk()->assertJsonPath('data.status', 'closed');
});

it('checks the packing ratio against the carton size', function () {
    actingAsRole('merchandiser', orderPermissions());
    $id = makeOrder($this, $this->f, [[$this->f['red'], $this->f['m'], 48]]);
    $rule = ['method' => 'size_ratio', 'pieces_per_carton' => 12, 'size_ratio' => [['size_id' => $this->f['m'], 'quantity' => 2], ['size_id' => $this->f['xl'], 'quantity' => 3]]];

    $this->putJson("/api/v1/orders/{$id}/packing", $rule)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['pieces_per_carton']]]);
    $this->putJson("/api/v1/orders/{$id}/packing", [...$rule, 'pieces_per_carton' => 25])->assertOk()->assertJsonPath('data.packing_rule.pieces_per_carton', 25);
    $this->putJson("/api/v1/orders/{$id}/packing", ['method' => 'solid', 'pieces_per_carton' => 24])->assertOk()->assertJsonPath('data.packing_rule.size_ratio', []);
});

it('keeps master data that styles and orders use', function () {
    actingAsRole('merchandiser', [...orderPermissions(), 'buyers.delete', 'materials.delete', 'materials.update', 'colours.delete', 'certifications.delete']);
    $id = makeOrder($this, $this->f, [[$this->f['red'], $this->f['m'], 5]]);

    $this->deleteJson("/api/v1/buyers/{$this->f['style']->buyer_id}")->assertUnprocessable();
    $this->deleteJson("/api/v1/materials/{$this->f['fabric']}")->assertUnprocessable();
    $this->deleteJson("/api/v1/colours/{$this->f['red']}")->assertUnprocessable();
    $this->deleteJson("/api/v1/colours/{$this->f['blue']}")->assertNoContent();
    $pieces = Unit::where('code', 'pcs')->value('id');
    $this->patchJson("/api/v1/materials/{$this->f['fabric']}", ['unit_id' => $pieces])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['unit_id']]]);

    $this->deleteJson("/api/v1/styles/{$this->f['style']->id}")->assertUnprocessable();
    $this->deleteJson("/api/v1/orders/{$id}")->assertNoContent();
    $this->deleteJson("/api/v1/styles/{$this->f['style']->id}")->assertNoContent();
    expect(Style::count())->toBe(0);
});

it('gives the default roles their order access', function () {
    $this->seed([RolesSeeder::class, OrdersModuleSeeder::class]);
    $can = fn (string $role, string $permission) => Role::findByName($role, 'api')->hasPermissionTo($permission);

    expect($can('merchandiser', 'orders.create'))->toBeTrue()
        ->and($can('merchandiser', 'orders.close'))->toBeFalse()
        ->and($can('merchandiser', 'order_plans.create'))->toBeFalse()
        ->and($can('planner', 'order_plans.create'))->toBeTrue()
        ->and($can('planner', 'orders.update'))->toBeFalse()
        ->and($can('general_manager', 'orders.close'))->toBeTrue()
        ->and($can('viewer', 'orders.view'))->toBeFalse();
});

it('refuses a delivery date before the order date', function () {
    actingAsRole('merchandiser', orderPermissions());
    $order = ['number' => 'PO-9', 'style_id' => $this->f['style']->id, 'order_date' => '2026-12-10', 'delivery_date' => '2026-12-01'];

    $this->postJson('/api/v1/orders', $order)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['delivery_date']]]);

    $id = $this->postJson('/api/v1/orders', [...$order, 'delivery_date' => '2027-01-01'])->assertCreated()->json('data.id');
    $this->patchJson("/api/v1/orders/{$id}", ['delivery_date' => '2026-12-09'])->assertUnprocessable();
});
