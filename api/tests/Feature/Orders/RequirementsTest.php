<?php

use App\Models\Batch;
use App\Models\Colour;
use App\Models\Material;
use App\Models\Order;
use App\Models\Size;
use App\Models\Unit;
use App\Support\Money;
use App\Support\OrderSplit;

beforeEach(function () {
    $this->f = orderFixtures();
    actingAsRole('planner', orderPermissions());
    $this->sizes = Size::query()->pluck('id', 'code');
});

/** An order of `$total` pieces over `$count` colours, split by the ratio 2 S, 3 M, 4 L, 2 XL, 1 XXL; its own bill of materials. */
function splitOrder(object $test, int $total, int $count): int
{
    $colours = array_map(fn (int $i) => Colour::create(['code' => "C{$i}", 'name' => "Colour {$i}"])->id, range(1, $count));
    $id = $test->postJson('/api/v1/orders', [
        'number' => 'PO-X', 'style_id' => $test->f['style']->id, 'order_date' => '2026-12-01', 'delivery_date' => '2027-03-01',
    ])->assertCreated()->json('data.id');

    $ratio = [['size_id' => $test->sizes['S'], 'pieces' => 2], ['size_id' => $test->sizes['M'], 'pieces' => 3], ['size_id' => $test->sizes['L'], 'pieces' => 4],
        ['size_id' => $test->sizes['XL'], 'pieces' => 2], ['size_id' => $test->sizes['XXL'], 'pieces' => 1]];

    $test->putJson("/api/v1/orders/{$id}/split", ['quantity' => $total, 'colours' => array_map(fn ($c) => ['colour_id' => $c], $colours), 'size_ratio' => $ratio])->assertOk();
    Order::findOrFail($id)->bomLines()->delete();

    return $id;
}

function bom(int $order, string $code, string $basis, string $consumption, string $wastage, string $rounding = 'none', bool $set = false, ?string $unit = null, ?string $factor = null): void
{
    $material = Material::create([
        'code' => $code, 'name' => $code, 'unit_id' => Unit::query()->where('code', $unit ?? 'pcs')->value('id'),
        'material_category_id' => Material::query()->value('material_category_id'),
        'purchase_unit_id' => $factor ? Unit::query()->where('code', $unit ?? 'pcs')->value('id') : null, 'purchase_factor' => $factor,
    ]);
    Order::findOrFail($order)->bomLines()->create([
        'material_id' => $material->id, 'basis' => $basis, 'consumption' => $consumption, 'wastage_percent' => $wastage, 'rounding' => $rounding, 'by_colour_set' => $set,
    ]);
}

it('splits the quantity equally across colours and by the ratio inside each, with exact totals', function () {
    $id = splitOrder($this, 50000, 5);

    $order = $this->getJson("/api/v1/orders/{$id}")->assertOk()->assertJsonPath('data.quantity', 50000);
    $perColour = collect($order->json('data.lines'))->groupBy('colour_id')->map(fn ($g) => $g->sum('quantity'));

    expect($perColour->values()->all())->toBe([10000, 10000, 10000, 10000, 10000])
        ->and($order->json('data.size_ratio'))->toHaveCount(5);

    // The ratio must add up to a batch, and colour quantities must add up to the total.
    $this->putJson("/api/v1/orders/{$id}/split", ['quantity' => 100, 'colours' => [['colour_id' => $this->f['red']]], 'size_ratio' => [['size_id' => $this->sizes['M'], 'pieces' => 5]]])
        ->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['details' => ['size_ratio']]]);
    $this->putJson("/api/v1/orders/{$id}/split", ['quantity' => 100, 'colours' => [['colour_id' => $this->f['red'], 'quantity' => 40]], 'size_ratio' => [['size_id' => $this->sizes['M'], 'pieces' => 12]]])
        ->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['details' => ['colours']]]);

    expect(OrderSplit::share(10, [1 => 1, 2 => 1, 3 => 1]))->toBe([1 => 4, 2 => 3, 3 => 3]);
});

it('reproduces the worked example of requirements', function () {
    $id = splitOrder($this, 50000, 5);
    bom($id, 'FABX', 'per_batch', '2', '0');
    bom($id, 'LBL', 'per_piece', '1', '10');
    bom($id, 'BTNX', 'per_batch', '120', '10', 'purchase_unit', false, 'pcs', '144');
    bom($id, 'CTN', 'per_batch', '1', '20', 'up', true);
    bom($id, 'TIS', 'per_piece', '1', '30');
    bom($id, 'PIN', 'per_batch', '240', '20');
    $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'confirmed'])->assertOk();

    $response = $this->putJson("/api/v1/orders/{$id}/plan", ['batch_size' => 12, 'material_need_by' => '2026-12-15', 'cutting_start' => '2026-12-20'])->assertOk();
    $m = collect($response->json('data.materials'))->keyBy('code');

    expect($m['FABX']['required_quantity'])->toBe('8334.0000') // 4167 batches
        ->and($m['LBL']['required_quantity'])->toBe('55000.0000')
        ->and($m['BTNX']['purchase_quantity'])->toBe('3820.0000')
        ->and($m['BTNX']['required_quantity'])->toBe('550080.0000')
        ->and($m['BTNX']['raw_quantity'])->toBe('550044.0000')
        ->and($m['BTNX']['rounding_loss'])->toBe('36.0000')
        ->and($m['CTN']['required_quantity'])->toBe('1001.0000') // 4167 / 5 colours = 833.4, plus 20 percent = 1000.08
        ->and($m['CTN']['rounding_loss'])->toBe('0.9200')
        ->and($m['TIS']['required_quantity'])->toBe('65000.0000')
        ->and($m['PIN']['required_quantity'])->toBe('1200096.0000')
        ->and($m['PIN']['inputs'][0])->toMatchArray(['basis' => 'per_batch', 'batches' => '4167.0000']);

    // A batch is one colour; each colour is cut into packs of 12.
    expect(Batch::where('order_id', $id)->whereNotNull('size_id')->count())->toBe(0)
        ->and(Batch::where('order_id', $id)->where('colour_id', Colour::where('code', 'C1')->value('id'))->count())->toBe(834);
});

it('applies each rounding rule', function () {
    $id = splitOrder($this, 1000, 1);
    // 1000 pieces x 1.2345 = 1234.5
    bom($id, 'R1', 'per_piece', '1.2345', '0', 'none');
    bom($id, 'R2', 'per_piece', '1.2345', '0', 'up');
    bom($id, 'R3', 'per_piece', '1.2345', '0', 'nearest_100');
    bom($id, 'R4', 'per_piece', '1.2345', '0', 'nearest_1000');
    bom($id, 'R5', 'per_order', '5', '0', 'purchase_unit', false, 'pcs', '12');
    $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'confirmed'])->assertOk();

    $m = collect($this->putJson("/api/v1/orders/{$id}/plan", ['batch_size' => 12, 'material_need_by' => '2026-12-15', 'cutting_start' => '2026-12-20'])->assertOk()->json('data.materials'))->keyBy('code');

    expect($m['R1']['required_quantity'])->toBe('1234.5000')
        ->and($m['R2']['required_quantity'])->toBe('1235.0000')
        ->and($m['R3']['required_quantity'])->toBe('1200.0000')
        ->and($m['R4']['required_quantity'])->toBe('1000.0000')
        ->and($m['R5']['required_quantity'])->toBe('12.0000')
        ->and($m['R5']['purchase_quantity'])->toBe('1.0000');
});

it('stores money in whole units of one ten-thousandth and converts exactly', function () {
    expect(Money::toStored('0.03'))->toBe(300)
        ->and(Money::toAmount(300))->toBe('0.0300')
        ->and(Money::toStored('12.3456'))->toBe(123456)
        // 2 USD at 110 BDT per USD, in BDT (rate 1).
        ->and(Money::convert(Money::toStored('2'), '110', '1'))->toBe(2_200_000);

    $id = splitOrder($this, 100, 1);
    $this->patchJson("/api/v1/orders/{$id}", ['currency' => 'USD', 'exchange_rate' => '110.5'])->assertOk()
        ->assertJsonPath('data.currency', 'USD')->assertJsonPath('data.exchange_rate', '110.500000');
    $this->patchJson("/api/v1/orders/{$id}", ['currency' => 'EUR'])->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['details' => ['currency']]]);
});

it('keeps the buyer requirements on the style', function () {
    $url = '/api/v1/styles/'.$this->f['style']->id;
    $this->patchJson($url, ['label_main' => 'Woven', 'buttons_front' => 7, 'buttons_cuff' => 2, 'pocket_count' => 1,
        'fabric_composition' => [['fibre' => 'cotton', 'percent' => 80], ['fibre' => 'polyester', 'percent' => 20]], 'wash_instruction' => 'Cold wash'])
        ->assertOk()->assertJsonPath('data.buttons_front', 7)->assertJsonPath('data.fabric_composition.1.fibre', 'polyester');

    $this->patchJson($url, ['fabric_composition' => [['fibre' => 'cotton', 'percent' => 70]]])->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['details' => ['fabric_composition']]]);
});
