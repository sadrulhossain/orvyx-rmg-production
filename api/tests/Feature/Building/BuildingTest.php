<?php

use App\Models\AuditLog;
use App\Models\Building;
use Database\Seeders\BuildingModuleSeeder;
use Illuminate\Support\Facades\DB;

it('requires authentication', function () {
    $this->getJson('/api/v1/buildings')->assertUnauthorized();
    $this->postJson('/api/v1/buildings', [])->assertUnauthorized();
});

it('forbids a user without permission', function () {
    actingAsRole('nobody');
    $item = Building::create(['code' => 'A', 'name' => 'A']);

    $this->getJson('/api/v1/buildings')->assertForbidden();
    $this->getJson("/api/v1/buildings/{$item->id}")->assertForbidden();
    $this->postJson('/api/v1/buildings', ['code' => 'B', 'name' => 'B'])->assertForbidden();
    $this->patchJson("/api/v1/buildings/{$item->id}", ['code' => 'B', 'name' => 'B'])->assertForbidden();
    $this->deleteJson("/api/v1/buildings/{$item->id}")->assertForbidden();
});

it('creates, shows, updates and deletes, and audits each change', function () {
    actingAsRole('manager', ['buildings.view', 'buildings.create', 'buildings.update', 'buildings.delete']);

    $id = $this->postJson('/api/v1/buildings', ['code' => 'F1', 'name' => 'First'])->assertSuccessful()->assertJsonPath('data.name', 'First')->json('data.id');
    $this->getJson('/api/v1/buildings')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/buildings/{$id}")->assertOk();
    $this->patchJson("/api/v1/buildings/{$id}", ['code' => 'F1', 'name' => 'Second'])->assertOk()->assertJsonPath('data.name', 'Second');
    $this->deleteJson("/api/v1/buildings/{$id}")->assertNoContent();

    expect(AuditLog::where('auditable_type', 'Building')->orderBy('id')->pluck('event')->all())->toBe(['created', 'updated', 'deleted']);
});

it('rejects invalid input with the field keys', function () {
    actingAsRole('manager', ['buildings.create']);

    $this->postJson('/api/v1/buildings', ['code' => '', 'name' => ''])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['code', 'name']]]);
});

it('seeds its menu entry idempotently', function () {
    $this->seed(BuildingModuleSeeder::class);
    $this->seed(BuildingModuleSeeder::class);

    expect(DB::table('menus')->where('permission_name', 'buildings.view')->count())->toBe(1);
});
