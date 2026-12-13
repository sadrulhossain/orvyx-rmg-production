<?php

use App\Models\AuditLog;
use App\Models\Building;
use App\Models\BuildingFloor;
use Database\Seeders\BuildingFloorModuleSeeder;
use Illuminate\Support\Facades\DB;

it('requires authentication', function () {
    $this->getJson('/api/v1/building-floors')->assertUnauthorized();
    $this->postJson('/api/v1/building-floors', [])->assertUnauthorized();
});

it('forbids a user without permission', function () {
    actingAsRole('nobody');
    $item = BuildingFloor::create(['building_id' => Building::create(['code' => 'B1', 'name' => 'B'])->id, 'code' => 'A', 'name' => 'A']);

    $this->getJson('/api/v1/building-floors')->assertForbidden();
    $this->getJson("/api/v1/building-floors/{$item->id}")->assertForbidden();
    $this->postJson('/api/v1/building-floors', ['building_id' => 1, 'code' => 'B', 'name' => 'B'])->assertForbidden();
    $this->patchJson("/api/v1/building-floors/{$item->id}", ['building_id' => 1, 'code' => 'B', 'name' => 'B'])->assertForbidden();
    $this->deleteJson("/api/v1/building-floors/{$item->id}")->assertForbidden();
});

it('creates, shows, updates and deletes, and audits each change', function () {
    actingAsRole('manager', ['building_floors.view', 'building_floors.create', 'building_floors.update', 'building_floors.delete']);
    $b = Building::create(['code' => 'B1', 'name' => 'Main'])->id;

    $id = $this->postJson('/api/v1/building-floors', ['building_id' => $b, 'code' => 'F1', 'name' => 'First'])->assertSuccessful()->assertJsonPath('data.name', 'First')->json('data.id');
    $this->getJson('/api/v1/building-floors')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/building-floors/{$id}")->assertOk();
    $this->patchJson("/api/v1/building-floors/{$id}", ['code' => 'F1', 'name' => 'Second'])->assertOk()->assertJsonPath('data.name', 'Second');
    $this->deleteJson("/api/v1/building-floors/{$id}")->assertNoContent();

    expect(AuditLog::where('auditable_type', 'BuildingFloor')->orderBy('id')->pluck('event')->all())->toBe(['created', 'updated', 'deleted']);
});

it('rejects invalid input with the field keys', function () {
    actingAsRole('manager', ['building_floors.create']);

    $this->postJson('/api/v1/building-floors', ['code' => '', 'name' => ''])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['building_id', 'code', 'name']]]);
});

it('seeds its menu entry idempotently', function () {
    $this->seed(BuildingFloorModuleSeeder::class);
    $this->seed(BuildingFloorModuleSeeder::class);

    expect(DB::table('menus')->where('permission_name', 'building_floors.view')->count())->toBe(1);
});
