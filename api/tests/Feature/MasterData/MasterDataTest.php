<?php

use App\Models\AuditLog;
use App\Models\Certification;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Menu;
use App\Models\Unit;
use App\Models\UnitConversion;
use Database\Seeders\MasterDataModuleSeeder;
use Database\Seeders\RolesSeeder;
use Spatie\Permission\Models\Role;

/** route => [permission module, valid create payload, a change] */
dataset('resources', [
    'buyers' => ['buyers', 'buyers', ['code' => 'ACME', 'name' => 'Acme'], ['name' => 'Acme Ltd']],
    'material categories' => ['material-categories', 'material_categories', ['code' => 'LACE', 'name' => 'Lace'], ['name' => 'Laces']],
    'units' => ['units', 'units', ['code' => 'pair', 'name' => 'Pair'], ['name' => 'Pairs']],
    'sizes' => ['sizes', 'sizes', ['code' => '3XL', 'name' => '3XL'], ['sort_order' => 70]],
    'colours' => ['colours', 'colours', ['code' => 'NVY', 'name' => 'Navy', 'hex' => '#001f3f'], ['name' => 'Navy blue']],
    'certifications' => ['certifications', 'certifications', ['code' => 'buyer_audit', 'name' => 'Buyer audit'], ['name' => 'Audit']],
]);

it('protects, creates, updates, deletes and audits', function (string $route, string $module, array $payload, array $change) {
    $this->getJson("/api/v1/{$route}")->assertUnauthorized();

    actingAsRole('nobody');
    $this->getJson("/api/v1/{$route}")->assertForbidden();
    $this->postJson("/api/v1/{$route}", $payload)->assertForbidden();

    actingAsRole('manager', ["{$module}.view", "{$module}.create", "{$module}.update", "{$module}.delete"]);

    $this->postJson("/api/v1/{$route}", [])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['code', 'name']]]);

    $id = $this->postJson("/api/v1/{$route}", $payload)->assertCreated()->assertJsonPath('data.is_active', true)->json('data.id');
    $this->postJson("/api/v1/{$route}", $payload)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['code']]]);
    $this->patchJson("/api/v1/{$route}/{$id}", $change)->assertOk()->assertJsonPath('data.'.array_key_first($change), reset($change));
    $this->getJson("/api/v1/{$route}/{$id}")->assertOk()->assertJsonPath('data.code', $payload['code']);
    $this->getJson("/api/v1/{$route}?search={$payload['code']}")->assertOk()->assertJsonCount(1, 'data');
    $this->deleteJson("/api/v1/{$route}/{$id}")->assertNoContent();

    expect(AuditLog::query()->where('auditable_type', '!=', 'User')->orderBy('id')->pluck('event')->all())->toBe(['created', 'updated', 'deleted']);
})->with('resources');

it('normalises codes', function () {
    actingAsRole('manager', ['buyers.create', 'units.create']);

    $this->postJson('/api/v1/buyers', ['code' => ' acme ', 'name' => 'Acme'])->assertCreated()->assertJsonPath('data.code', 'ACME');
    $this->postJson('/api/v1/units', ['code' => 'PAIR', 'name' => 'Pair'])->assertCreated()->assertJsonPath('data.code', 'pair');
});

it('manages materials with their category and unit', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('manager', ['materials.view', 'materials.create', 'materials.update']);
    $category = MaterialCategory::where('code', 'FABRIC')->value('id');
    $unit = Unit::where('code', 'm')->value('id');

    $this->postJson('/api/v1/materials', ['code' => 'F1', 'name' => 'Poplin', 'material_category_id' => 999999, 'unit_id' => $unit, 'wastage_percent' => 101])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['material_category_id', 'wastage_percent']]]);

    $this->postJson('/api/v1/materials', ['code' => 'F1', 'name' => 'Poplin', 'material_category_id' => $category, 'unit_id' => $unit, 'wastage_percent' => 3.5])
        ->assertCreated()
        ->assertJsonPath('data.category_name', 'Fabric')
        ->assertJsonPath('data.unit_code', 'm')
        ->assertJsonPath('data.wastage_percent', '3.50');
});

it('filters and sorts on the server, and rejects unknown sort columns', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('viewer', ['units.view', 'sizes.view']);
    Unit::where('code', 'roll')->update(['is_active' => false]);

    $this->getJson('/api/v1/units?is_active=0')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'roll');
    $this->getJson('/api/v1/units?sort=-code')->assertOk()->assertJsonPath('data.0.code', 'yd');
    $this->getJson('/api/v1/units?search=%25')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/sizes')->assertOk()->assertJsonPath('data.0.code', 'XS');
    $this->getJson('/api/v1/units?sort=created_at')->assertUnprocessable();
    expect($this->getJson('/api/v1/units?all=1')->assertOk()->json('meta'))->toBeNull();
});

it('refuses to delete records in use and standard certifications', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('manager', ['units.delete', 'material_categories.delete', 'certifications.delete', 'certifications.update']);
    $unit = Unit::where('code', 'm')->firstOrFail();
    $category = MaterialCategory::where('code', 'FABRIC')->firstOrFail();
    Material::create(['code' => 'F1', 'name' => 'Poplin', 'material_category_id' => $category->id, 'unit_id' => $unit->id]);

    $this->deleteJson("/api/v1/units/{$unit->id}")->assertUnprocessable();
    $this->deleteJson("/api/v1/material-categories/{$category->id}")->assertUnprocessable();

    $gots = Certification::where('code', 'gots')->firstOrFail();
    $this->deleteJson("/api/v1/certifications/{$gots->id}")->assertUnprocessable();
    $this->patchJson("/api/v1/certifications/{$gots->id}", ['code' => 'other', 'is_active' => false])
        ->assertOk()->assertJsonPath('data.code', 'gots')->assertJsonPath('data.is_active', false);
});

it('stores a unit pair once, in one direction', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('manager', ['unit_conversions.view', 'unit_conversions.create', 'unit_conversions.update']);
    [$m, $yd, $kg] = array_map(fn ($code) => Unit::where('code', $code)->value('id'), ['m', 'yd', 'kg']);

    $this->postJson('/api/v1/unit-conversions', ['from_unit_id' => $m, 'to_unit_id' => $yd, 'factor' => 1.0936])->assertUnprocessable();
    $this->postJson('/api/v1/unit-conversions', ['from_unit_id' => $m, 'to_unit_id' => $m, 'factor' => 1])->assertUnprocessable();
    $this->postJson('/api/v1/unit-conversions', ['from_unit_id' => $kg, 'to_unit_id' => $m, 'factor' => 0])->assertUnprocessable();

    $existing = UnitConversion::where('from_unit_id', $yd)->firstOrFail();
    $this->patchJson("/api/v1/unit-conversions/{$existing->id}", ['from_unit_id' => $yd, 'to_unit_id' => $m, 'factor' => 0.9])
        ->assertOk()->assertJsonPath('data.factor', '0.90000000');
});

it('seeds once and never undoes the client\'s edits', function () {
    $this->seed([RolesSeeder::class, MasterDataModuleSeeder::class]);
    $counts = fn () => [Unit::count(), MaterialCategory::count(), UnitConversion::count(), Certification::count(), Menu::count()];
    $first = $counts();

    Unit::where('code', 'roll')->delete();
    Certification::where('code', 'gots')->update(['name' => 'Our GOTS']);
    Menu::where('title', 'Master data')->update(['title' => 'Basics']);
    Menu::where('permission_name', 'buyers.view')->update(['title' => 'Customers', 'sort' => 999, 'active' => false]);

    $this->seed(MasterDataModuleSeeder::class);

    expect($counts())->toBe([$first[0] - 1, ...array_slice($first, 1)])
        ->and(Certification::where('code', 'gots')->value('name'))->toBe('Our GOTS')
        ->and(Menu::where('title', 'Master data')->exists())->toBeFalse()
        ->and(Menu::where('permission_name', 'buyers.view')->first()->only(['title', 'sort', 'active']))->toBe(['title' => 'Customers', 'sort' => 999, 'active' => false]);
});

it('gives the default roles their master data access', function () {
    $this->seed([RolesSeeder::class, MasterDataModuleSeeder::class]);
    $role = fn (string $name) => Role::findByName($name, 'api');

    expect($role('merchandiser')->hasPermissionTo('buyers.delete'))->toBeTrue()
        ->and($role('planner')->hasPermissionTo('materials.view'))->toBeTrue()
        ->and($role('planner')->hasPermissionTo('materials.create'))->toBeFalse()
        ->and($role('line_supervisor')->hasPermissionTo('materials.view'))->toBeFalse();
});
