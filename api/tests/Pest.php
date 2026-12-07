<?php

use App\Models\Buyer;
use App\Models\Colour;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Size;
use App\Models\Style;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\MasterDataModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/**
 * Create a user holding a role with the given permissions and authenticate as it on the api guard.
 *
 * @param  list<string>  $permissions
 */
function actingAsRole(string $role, array $permissions = []): User
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $role = Role::findOrCreate($role, 'api');

    foreach ($permissions as $name) {
        $role->givePermissionTo(Permission::findOrCreate($name, 'api'));
    }

    $user = User::factory()->create()->assignRole($role);

    Passport::actingAs($user, [], 'api');

    return $user;
}

/**
 * Master data plus a style whose bill of materials is: 1.5 m of fabric per shirt (4% wastage), and one extra
 * button per XL shirt.
 *
 * @return array{style: Style, red: int, blue: int, m: int, xl: int, fabric: int, button: int}
 */
function orderFixtures(): array
{
    (new MasterDataModuleSeeder)->run();

    $id = fn (string $model, string $code) => $model::query()->where('code', $code)->value('id');
    $buyer = Buyer::create(['code' => 'ACME', 'name' => 'Acme']);
    $red = Colour::create(['code' => 'RED', 'name' => 'Red'])->id;
    $blue = Colour::create(['code' => 'BLUE', 'name' => 'Blue'])->id;
    $xl = $id(Size::class, 'XL');
    $material = fn (string $code, string $unit, string $wastage) => Material::create([
        'code' => $code, 'name' => $code, 'unit_id' => $id(Unit::class, $unit),
        'material_category_id' => $id(MaterialCategory::class, 'FABRIC'), 'wastage_percent' => $wastage,
    ])->id;
    $fabric = $material('FAB', 'm', '4');
    $button = $material('BTN', 'pcs', '0');

    $style = Style::create(['code' => 'SH1', 'name' => 'Shirt', 'buyer_id' => $buyer->id, 'garment_type' => 'woven_shirt']);
    $style->bomLines()->create(['material_id' => $fabric, 'consumption' => '1.5', 'wastage_percent' => '4']);
    $style->bomLines()->create(['material_id' => $button, 'size_id' => $xl, 'consumption' => '1']);

    return ['style' => $style, 'red' => $red, 'blue' => $blue, 'm' => $id(Size::class, 'M'), 'xl' => $xl, 'fabric' => $fabric, 'button' => $button];
}

/** @return list<string> */
function orderPermissions(): array
{
    return [
        'styles.view', 'styles.create', 'styles.update', 'styles.delete',
        'orders.view', 'orders.create', 'orders.update', 'orders.delete',
        'order_plans.view', 'order_plans.create', 'order_plans.update', 'order_plans.delete',
        'material_readiness.view', 'material_readiness.create', 'material_readiness.delete',
    ];
}

/** @param  list<array{int, int, int}>  $lines  colour, size, quantity */
function makeOrder(object $test, array $f, array $lines, string $number = 'PO-1'): int
{
    $id = $test->postJson('/api/v1/orders', [
        'number' => $number, 'style_id' => $f['style']->id, 'order_date' => '2026-12-01', 'delivery_date' => '2027-03-01',
    ])->assertCreated()->json('data.id');

    $test->putJson("/api/v1/orders/{$id}/lines", ['lines' => array_map(fn ($l) => ['colour_id' => $l[0], 'size_id' => $l[1], 'quantity' => $l[2]], $lines)])->assertOk();

    return $id;
}
