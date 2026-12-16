<?php

use App\Models\Bundle;
use App\Models\Line;
use App\Models\Machine;
use App\Models\Operation;
use App\Models\Order;
use App\Models\Section;
use App\Models\User;
use App\Services\LineLoading;
use Database\Seeders\ProductionModuleSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->f = orderFixtures();
    actingAsRole('tester', productionPermissions());
});

/** @return list<string> */
function productionPermissions(): array
{
    $crud = fn (string $m) => ["{$m}.view", "{$m}.create", "{$m}.update", "{$m}.delete"];

    return [
        ...orderPermissions(), ...$crud('sections'), ...$crud('lines'), ...$crud('machines'), ...$crud('operations'),
        'process_templates.view', 'process_templates.update', 'line_loading.view', 'line_loading.create', 'line_loading.delete', ...$crud('cutting'),
    ];
}

/** A planned order of 30 red M and 13 red XL shirts. */
function plannedOrder(object $test): int
{
    $f = $test->f;
    $id = makeOrder($test, $f, [[$f['red'], $f['m'], 30], [$f['red'], $f['xl'], 13]]);
    $test->patchJson("/api/v1/orders/{$id}/status", ['status' => 'confirmed'])->assertOk();
    $test->putJson("/api/v1/orders/{$id}/plan", ['batch_size' => 12, 'material_need_by' => '2026-12-15', 'cutting_start' => '2026-12-20'])->assertOk();
    approveOrder($test, $id);

    return $id;
}

function approveOrder(object $test, int $id): void
{
    $test->putJson("/api/v1/orders/{$id}/approval", ['approval_date' => '2026-12-01', 'approval_reference' => 'APP-1', 'approved_by' => 'Buyer QA'])->assertOk();
}

function cuttingTable(string $code = 'CT9'): int
{
    return Line::query()->where('code', $code)->value('id') ?? makeLine($code, 'cutting')->id;
}

function makeLine(string $code, string $type, int $operators = 20): Line
{
    $section = Section::firstOrCreate(['code' => strtoupper($type)], ['name' => $type, 'stage_type' => $type]);

    return Line::create(['code' => $code, 'name' => $code, 'section_id' => $section->id, 'operators' => $operators]);
}

it('protects the production endpoints', function () {
    auth()->forgetGuards();
    $paths = ['sections', 'lines', 'machines', 'operations', 'process-templates', 'line-allocations', 'cutting/orders'];

    foreach ($paths as $path) {
        actingAsRole('nobody');
        $this->getJson("/api/v1/{$path}")->assertForbidden();
    }

    $this->postJson('/api/v1/line-allocations', [])->assertForbidden();
    $this->putJson('/api/v1/process-templates/woven_shirt', [])->assertForbidden();
});

it('counts the workers a line can seat and guards its section', function () {
    $line = makeLine('L1', 'sewing', 20);
    $line->update(['helpers' => 3]);
    expect($line->fresh()->workers())->toBe(23);

    foreach (range(1, 12) as $i) {
        Machine::create(['code' => "MC{$i}", 'name' => 'Lockstitch', 'line_id' => $line->id]);
    }

    $this->getJson("/api/v1/lines/{$line->id}")->assertOk()->assertJsonPath('data.machines_count', 12)->assertJsonPath('data.workers', 15);
    $this->deleteJson("/api/v1/sections/{$line->section_id}")->assertUnprocessable();
    $this->deleteJson("/api/v1/lines/{$line->id}")->assertUnprocessable();
});

it('lets the factory change a template without touching orders already planned', function () {
    $order = plannedOrder($this);
    $stages = [
        ['key' => 'cutting', 'label' => 'Cutting', 'type' => 'cutting', 'after' => []],
        ['key' => 'assembly', 'label' => 'Assembly', 'type' => 'sewing', 'after' => ['cutting']],
    ];

    $this->putJson('/api/v1/process-templates/woven_shirt', ['stages' => array_reverse($stages)])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['stages.0.after']]]);
    $this->putJson('/api/v1/process-templates/woven_shirt', ['stages' => $stages])->assertOk()->assertJsonPath('data.changed', true);
    $this->putJson('/api/v1/process-templates/spacesuit', ['stages' => $stages])->assertNotFound();

    expect($this->getJson("/api/v1/orders/{$order}/stages")->json('data'))->toHaveCount(count(config('process_templates.defaults.woven_shirt.stages')));

    $this->deleteJson('/api/v1/process-templates/woven_shirt')->assertOk()->assertJsonPath('data.changed', false);
});

it('switches off only optional stages', function () {
    $order = plannedOrder($this);
    $stages = collect($this->getJson("/api/v1/orders/{$order}/stages")->json('data'))->keyBy('key');

    $this->patchJson("/api/v1/orders/{$order}/stages/{$stages['assembly']['id']}", ['enabled' => false])->assertUnprocessable();
    $this->patchJson("/api/v1/orders/{$order}/stages/{$stages['washing']['id']}", ['outsourced' => true])->assertOk();
    $this->patchJson("/api/v1/orders/{$order}/stages/{$stages['washing']['id']}", ['enabled' => false])->assertOk();

    $this->deleteJson("/api/v1/orders/{$order}/plan")->assertNoContent();
    expect(Order::find($order)->stages()->count())->toBe(0);
});

it('works out hourly targets and the finishing day exactly', function () {
    // 23 workers x 60 minutes x 60% / 18.4 minutes = 45.
    expect(LineLoading::hourlyTarget(23, '60', '18.400'))->toBe(45)
        ->and(LineLoading::hourlyTarget(20, '50', '2.000'))->toBe(300)
        // Thursday 10 December 2026: two days of work skip the Friday.
        ->and(LineLoading::endDate(Carbon::parse('2026-12-10'), 100, 10)->format('Y-m-d'))->toBe('2026-12-12')
        ->and(LineLoading::endDate(Carbon::parse('2026-12-11'), 80, 10)->format('Y-m-d'))->toBe('2026-12-12');
});

it('loads a stage on a matching line from the style standard times', function () {
    $order = plannedOrder($this);
    $sewing = makeLine('L1', 'sewing', 10);
    $cutting = makeLine('CT1', 'cutting', 4);
    $join = Operation::create(['code' => 'JOIN', 'name' => 'Join', 'stage_type' => 'sewing', 'smv' => '8']);
    $hem = Operation::create(['code' => 'HEM', 'name' => 'Hem', 'stage_type' => 'sewing', 'smv' => '2']);
    $style = $this->f['style']->id;

    $this->putJson("/api/v1/styles/{$style}/operations", ['lines' => [['operation_id' => $join->id, 'stage_key' => 'nowhere']]])->assertUnprocessable();
    $this->putJson("/api/v1/styles/{$style}/operations", ['lines' => [
        ['operation_id' => $join->id, 'stage_key' => 'assembly'],
        ['operation_id' => $hem->id, 'stage_key' => 'assembly', 'smv' => 4],
    ]])->assertOk()->assertJsonPath('data.total_smv', '12.000');

    $load = ['order_id' => $order, 'line_id' => $sewing->id, 'stage_key' => 'assembly', 'quantity' => 43, 'start_date' => '2026-12-20'];

    $this->postJson('/api/v1/line-allocations', [...$load, 'line_id' => $cutting->id])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['line_id']]]);
    $this->postJson('/api/v1/line-allocations', [...$load, 'quantity' => 44])->assertUnprocessable();
    // No standard time for cutting: the target has to be typed.
    $this->postJson('/api/v1/line-allocations', [...$load, 'line_id' => $cutting->id, 'stage_key' => 'cutting'])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['hourly_target']]]);

    // 10 workers x 60 x 60% / 12 = 30 an hour; 43 pieces fit in a day.
    $id = $this->postJson('/api/v1/line-allocations', $load)->assertCreated()
        ->assertJsonPath('data.hourly_target', 30)->assertJsonPath('data.end_date', '2026-12-20')->assertJsonPath('data.late', false)->json('data.id');

    $this->getJson('/api/v1/line-allocations?from=2026-12-01')->assertOk()->assertJsonPath('data.orders.0.number', 'PO-1');
    $this->deleteJson("/api/v1/line-allocations/{$id}")->assertNoContent();
});

it('cuts a lay into bundles of one size and one shade and tracks the fabric', function () {
    $order = plannedOrder($this);
    $lay = [
        'line_id' => cuttingTable(), 'material_id' => $this->f['fabric'], 'colour_id' => $this->f['red'], 'marker_length' => 3, 'lay_date' => '2026-12-20',
        'ratio' => [['size_id' => $this->f['m'], 'pieces' => 2], ['size_id' => $this->f['xl'], 'pieces' => 1]],
        'rolls' => [
            ['roll_number' => 'R1', 'shade_lot' => 'A', 'plies' => 10, 'fabric_used' => 33],
            ['roll_number' => 'R2', 'shade_lot' => 'B', 'plies' => 5, 'fabric_used' => 17],
        ],
    ];

    $this->postJson("/api/v1/orders/{$order}/lays", [...$lay, 'colour_id' => $this->f['blue']])->assertUnprocessable();
    $id = $this->postJson("/api/v1/orders/{$order}/lays", $lay)->assertCreated()->assertJsonPath('data.lays.0.pieces', 45)->json('data.lays.0.id');

    $this->postJson("/api/v1/lays/{$id}/cut")->assertOk()->assertJsonPath('data.order.status', 'in_production')->assertJsonPath('data.lays.0.status', 'cut');
    $this->postJson("/api/v1/lays/{$id}/cut")->assertUnprocessable();
    $this->putJson("/api/v1/lays/{$id}", $lay)->assertUnprocessable();

    // One bundle per marker position and shade: pieces 1-10 are shade A, 11-15 shade B.
    expect(Bundle::orderBy('number')->get()->map(fn (Bundle $b) => "{$b->shade_lot}:{$b->first_piece}-{$b->lastPiece()}")->all())
        ->toBe(['A:1-10', 'A:1-10', 'A:1-10', 'B:11-15', 'B:11-15', 'B:11-15']);

    $view = $this->getJson("/api/v1/orders/{$order}/cutting")->assertOk();
    // Allowed for 45 pieces: 45 x 1.5 x 1.04 = 70.2; used 50.
    expect($view->json('data.fabric.0'))->toMatchArray(['allowed' => '70.2000', 'used' => '50.0000', 'balance' => '20.2000'])
        ->and(collect($view->json('data.counts'))->firstWhere('size_id', $this->f['m']))->toMatchArray(['ordered' => 30, 'cut' => 30]);

    $bundle = $this->getJson("/api/v1/orders/{$order}/bundles?lay_id={$id}")->assertJsonCount(6, 'data')->assertJsonPath('data.0.code', 'PO-1#1')->json('data.0.id');

    $this->postJson("/api/v1/bundles/{$bundle}/replacements", ['quantity' => 2, 'fabric_used' => 3, 'note' => 'Oil stain'])->assertCreated();
    $this->getJson("/api/v1/orders/{$order}/cutting")->assertJsonPath('data.fabric.0.used', '53.0000');

    // Work is recorded against a bundle, so the cut can no longer be taken back.
    $this->postJson("/api/v1/lays/{$id}/reopen")->assertUnprocessable();
    $this->deleteJson("/api/v1/orders/{$order}/plan")->assertUnprocessable();
});

it('takes back a cut with nothing recorded against it', function () {
    $order = plannedOrder($this);
    $id = $this->postJson("/api/v1/orders/{$order}/lays", [
        'line_id' => cuttingTable(), 'material_id' => $this->f['fabric'], 'colour_id' => $this->f['red'], 'marker_length' => 1.5, 'lay_date' => '2026-12-20',
        'ratio' => [['size_id' => $this->f['m'], 'pieces' => 1]],
        'rolls' => [['roll_number' => 'R1', 'shade_lot' => 'A', 'plies' => 30, 'fabric_used' => 45]],
    ])->json('data.lays.0.id');

    $this->postJson("/api/v1/lays/{$id}/cut")->assertOk();
    $this->postJson("/api/v1/lays/{$id}/reopen")->assertOk()->assertJsonPath('data.lays.0.status', 'draft');
    expect(Bundle::count())->toBe(0);
    $this->deleteJson("/api/v1/lays/{$id}")->assertNoContent();
});

it('gives the default roles their production access', function () {
    $this->seed([RolesSeeder::class, ProductionModuleSeeder::class]);
    $can = fn (string $role, string $permission) => Role::findByName($role, 'api')->hasPermissionTo($permission);

    expect($can('cutting_incharge', 'cutting.create'))->toBeTrue()
        ->and($can('cutting_incharge', 'line_loading.create'))->toBeFalse()
        ->and($can('planner', 'line_loading.create'))->toBeTrue()
        ->and($can('planner', 'cutting.create'))->toBeFalse()
        ->and($can('line_supervisor', 'line_loading.view'))->toBeTrue()
        ->and($can('general_manager', 'cutting.view'))->toBeTrue()
        ->and($can('viewer', 'cutting.view'))->toBeFalse();
});

it('frees the lines and freezes the lays of a cancelled order', function () {
    $order = plannedOrder($this);
    $line = makeLine('L1', 'sewing');
    $this->postJson('/api/v1/line-allocations', ['order_id' => $order, 'line_id' => $line->id, 'stage_key' => 'assembly', 'quantity' => 10, 'start_date' => '2026-12-20', 'hourly_target' => 5])->assertCreated();
    $lay = [
        'line_id' => cuttingTable(), 'material_id' => $this->f['fabric'], 'colour_id' => $this->f['red'], 'marker_length' => 1.5, 'lay_date' => '2026-12-20',
        'ratio' => [['size_id' => $this->f['m'], 'pieces' => 1]],
        'rolls' => [['roll_number' => 'R1', 'shade_lot' => 'A', 'plies' => 5, 'fabric_used' => 8]],
    ];
    $id = $this->postJson("/api/v1/orders/{$order}/lays", $lay)->assertCreated()->json('data.lays.0.id');

    $this->patchJson("/api/v1/orders/{$order}/status", ['status' => 'cancelled'])->assertOk();

    $this->getJson('/api/v1/line-allocations?from=2026-12-01')->assertJsonCount(0, 'data.lines.0.allocations');
    $this->putJson("/api/v1/lays/{$id}", $lay)->assertUnprocessable();
});

it('makes a bundle per piece position on the marker, numbered by ply', function () {
    $order = plannedOrder($this);
    $lay = [
        'line_id' => cuttingTable(), 'material_id' => $this->f['fabric'], 'colour_id' => $this->f['red'], 'marker_length' => 2, 'lay_date' => '2026-12-20',
        'ratio' => [['size_id' => $this->f['m'], 'pieces' => 2]],
        'rolls' => [['roll_number' => 'R1', 'shade_lot' => 'A', 'plies' => 70, 'fabric_used' => 150]],
    ];
    $id = $this->postJson("/api/v1/orders/{$order}/lays", $lay)->assertCreated()->assertJsonPath('data.lays.0.fabric_cut', '140.0000')->json('data.lays.0.id');
    $this->postJson("/api/v1/lays/{$id}/cut")->assertOk();

    $this->getJson("/api/v1/orders/{$order}/bundles")->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.first_piece', 1)->assertJsonPath('data.0.last_piece', 70)
        ->assertJsonPath('data.1.first_piece', 1)->assertJsonPath('data.1.last_piece', 70);
    expect((int) Bundle::sum('quantity'))->toBe(140);

    // Defective pieces are named by number: inside the bundle, one for each.
    $bundle = Bundle::query()->value('id');
    $entry = ['quantity' => 2, 'fabric_used' => 1, 'note' => 'Hole'];
    foreach ([[3], [3, 71]] as $numbers) {
        $this->postJson("/api/v1/bundles/{$bundle}/replacements", [...$entry, 'piece_numbers' => $numbers])
            ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['piece_numbers']]]);
    }
    $this->postJson("/api/v1/bundles/{$bundle}/replacements", [...$entry, 'piece_numbers' => [9, 3]])->assertCreated();
    expect(Bundle::find($bundle)->events()->value('piece_numbers'))->toBe([3, 9]);
});

it('refuses cut entry until the buyer approval is recorded', function () {
    $order = plannedOrder($this);
    $this->deleteJson("/api/v1/orders/{$order}/approval")->assertOk()->assertJsonPath('data.approval_date', null);
    $lay = [
        'line_id' => cuttingTable(), 'material_id' => $this->f['fabric'], 'colour_id' => $this->f['red'], 'marker_length' => 1, 'lay_date' => '2026-12-20',
        'ratio' => [['size_id' => $this->f['m'], 'pieces' => 1]],
        'rolls' => [['roll_number' => 'R1', 'shade_lot' => 'A', 'plies' => 5, 'fabric_used' => 8]],
    ];

    $this->postJson("/api/v1/orders/{$order}/lays", $lay)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['order']]]);
    $this->putJson("/api/v1/orders/{$order}/approval", [])->assertUnprocessable()
        ->assertJsonStructure(['error' => ['details' => ['approval_date', 'approval_reference', 'approved_by']]]);
    approveOrder($this, $order);
    $id = $this->postJson("/api/v1/orders/{$order}/lays", $lay)->assertCreated()->json('data.lays.0.id');
    $this->postJson("/api/v1/lays/{$id}/cut")->assertOk();
    $this->deleteJson("/api/v1/orders/{$order}/approval")->assertUnprocessable();
});

it('reports fabric wastage against the bill of materials allowance', function () {
    $order = plannedOrder($this);
    $lay = [
        'line_id' => cuttingTable(), 'material_id' => $this->f['fabric'], 'colour_id' => $this->f['red'], 'marker_length' => 3, 'lay_date' => '2026-12-20',
        'ratio' => [['size_id' => $this->f['m'], 'pieces' => 2]],
        'rolls' => [['roll_number' => 'R1', 'shade_lot' => 'A', 'plies' => 10, 'fabric_used' => 32]],
    ];

    $this->postJson("/api/v1/orders/{$order}/lays", [...$lay, 'fabric_cut' => 33])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['fabric_cut']]]);
    $id = $this->postJson("/api/v1/orders/{$order}/lays", $lay)->assertCreated()->json('data.lays.0.id');
    $this->postJson("/api/v1/lays/{$id}/cut")->assertOk();

    // (32 - 30) / 32 = 6.25 percent against an allowance of 4.
    expect($this->getJson("/api/v1/orders/{$order}/cutting")->json('data.fabric.0'))
        ->toMatchArray(['used' => '32.0000', 'cut' => '30.0000', 'wastage_percent' => '6.25', 'allowance_percent' => '4.00']);
});

it('keeps one cutting user per table', function () {
    $order = plannedOrder($this);
    $table = cuttingTable();
    $mine = User::factory()->create();
    $other = User::factory()->create();
    $lay = [
        'line_id' => $table, 'material_id' => $this->f['fabric'], 'colour_id' => $this->f['red'], 'marker_length' => 1, 'lay_date' => '2026-12-20',
        'ratio' => [['size_id' => $this->f['m'], 'pieces' => 1]],
        'rolls' => [['roll_number' => 'R1', 'shade_lot' => 'A', 'plies' => 5, 'fabric_used' => 8]],
    ];

    actingAsRole('staffer', ['line_staff.view', 'line_staff.update']);
    $this->putJson("/api/v1/line-staff/{$table}", ['user_ids' => [$mine->id, $other->id]])->assertUnprocessable();
    $this->putJson("/api/v1/line-staff/{$table}", ['user_ids' => [$mine->id]])->assertOk();

    actingAsRole('cutter', ['cutting.view', 'cutting.create']);
    $this->postJson("/api/v1/orders/{$order}/lays", $lay)->assertForbidden();
});
