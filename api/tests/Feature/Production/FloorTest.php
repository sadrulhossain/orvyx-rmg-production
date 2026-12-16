<?php

use App\Models\DefectCode;
use App\Models\LineHourOutput;
use App\Models\LineStaff;
use App\Models\Order;
use App\Models\StageCount;
use Database\Seeders\ProductionModuleSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->f = orderFixtures();
    $this->seed(ProductionModuleSeeder::class);
    $this->user = actingAsRole('floor', floorPermissions());
    $this->order = plannedOrder($this);
    washBeforeCheck($this->order);
    $this->line = makeLine('L1', 'sewing');
    $this->day = now()->format('Y-m-d');
});

/** These tests wash the pieces before the end-of-line check, as some factories arrange their template. */
function washBeforeCheck(int $order): void
{
    $stages = Order::findOrFail($order)->stages()->get()->keyBy('key');
    $at = $stages['inline_qc']->sort;
    Order::findOrFail($order)->stages()->where('sort', '>=', $at)->increment('sort');
    $stages['washing']->update(['after' => ['assembly'], 'sort' => $at]);
    $stages['inline_qc']->update(['after' => ['washing']]);
    $stages['label_attach']->update(['after' => ['button_qc']]);
}

/** @return list<string> */
function floorPermissions(): array
{
    return [
        ...productionPermissions(),
        'floor_tracking.view', 'floor_tracking.create', 'floor_tracking.delete', 'floor_tracking.all_lines',
        'outsourced_jobs.view', 'outsourced_jobs.create', 'outsourced_jobs.update', 'outsourced_jobs.delete',
        'quality.view', 'quality.create', 'quality.delete',
        'inspections.view', 'inspections.create', 'inspections.update', 'inspections.delete',
        'defect_codes.view', 'defect_codes.create', 'defect_codes.update', 'defect_codes.delete',
        'line_staff.view', 'line_staff.update',
    ];
}

/** Cuts 20 red M shirts into one bundle (one marker position, 20 plies); returns the lay. */
function cutShirts(object $test): int
{
    approveOrder($test, $test->order);
    $id = $test->postJson("/api/v1/orders/{$test->order}/lays", [
        'line_id' => cuttingTable(), 'material_id' => $test->f['fabric'], 'colour_id' => $test->f['red'], 'marker_length' => 1.5, 'lay_date' => '2026-12-08',
        'ratio' => [['size_id' => $test->f['m'], 'pieces' => 1]],
        'rolls' => [['roll_number' => 'R1', 'shade_lot' => 'A', 'plies' => 20, 'fabric_used' => 30]],
    ])->json('data.lays.0.id');
    $test->postJson("/api/v1/lays/{$id}/cut")->assertOk();

    return $id;
}

/** @param  array<string, mixed>  $extra */
function count_(object $test, string $stage, int $in, int $out, array $extra = []): mixed
{
    return $test->postJson('/api/v1/floor/counts', [
        'line_id' => $test->line->id, 'order_id' => $test->order, 'stage_key' => $stage,
        'work_date' => $test->day, 'hour' => 9, 'quantity_in' => $in, 'quantity_out' => $out, ...$extra,
    ]);
}

/** Passes `$pieces` through every sub-assembly and puts them into assembly. */
function feedAssembly(object $test, int $pieces): void
{
    $prep = makeLine('P1', 'sub_assembly');

    foreach (['collar', 'cuff', 'sleeve', 'front', 'back'] as $stage) {
        count_($test, $stage, $pieces, $pieces, ['line_id' => $prep->id])->assertCreated();
    }

    count_($test, 'assembly', $pieces, 0)->assertCreated();
}

/** @param  array<string, mixed>  $extra */
function defect(object $test, string $action, int $quantity, array $extra = []): mixed
{
    return $test->postJson('/api/v1/quality/defects', [
        'line_id' => $test->line->id, 'order_id' => $test->order, 'stage_key' => 'inline_qc', 'work_date' => $test->day, 'hour' => 10,
        'defect_code' => 'open_seam', 'quantity' => $quantity, 'action' => $action, 'operator_ref' => 'E-12', ...$extra,
    ]);
}

it('protects the floor and quality endpoints', function () {
    actingAsRole('nobody');

    foreach (['floor/options', 'floor/orders', 'outsourced-jobs', 'inspections', 'line-staff', 'defect-codes', "orders/{$this->order}/progress"] as $path) {
        $this->getJson("/api/v1/{$path}")->assertForbidden();
    }

    $this->getJson("/api/v1/quality?date={$this->day}")->assertForbidden();
    $this->postJson('/api/v1/floor/counts', [])->assertForbidden();
    $this->postJson('/api/v1/quality/defects', [])->assertForbidden();
    $this->postJson('/api/v1/outsourced-jobs', [])->assertForbidden();
    $this->postJson('/api/v1/inspections', [])->assertForbidden();
    $this->putJson("/api/v1/line-staff/{$this->line->id}", ['user_ids' => []])->assertForbidden();

    auth()->forgetGuards();
    $this->getJson('/api/v1/floor/options')->assertUnauthorized();
});

it('lets a stage take no more than the stages before it passed', function () {
    count_($this, 'collar', 5, 0, ['line_id' => makeLine('P0', 'sub_assembly')->id])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['quantity']]]);

    $lay = cutShirts($this);
    feedAssembly($this, 20);

    count_($this, 'assembly', 1, 0)->assertUnprocessable();
    count_($this, 'assembly', 0, 21)->assertUnprocessable();
    count_($this, 'assembly', 0, 15)->assertCreated();
    count_($this, 'cutting', 1, 0)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['stage_key']]]);
    count_($this, 'collar', 1, 0)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['line_id']]]);
    count_($this, 'assembly', 0, 0)->assertUnprocessable();

    $rows = collect($this->getJson("/api/v1/orders/{$this->order}/progress")->assertOk()->json('data'))->keyBy('key');
    expect($rows['assembly'])->toMatchArray(['in' => 20, 'out' => 15, 'wip' => 5, 'waiting' => 0])
        // Washing is optional and still on, so the end-of-line check waits for it.
        ->and($rows['inline_qc']['waiting'])->toBe(0);

    // The stages after cutting have taken the pieces, so the cut stays.
    $this->postJson("/api/v1/lays/{$lay}/reopen")->assertUnprocessable();
});

it('keeps hourly totals in step and takes back a wrong count', function () {
    cutShirts($this);
    feedAssembly($this, 20);
    $first = count_($this, 'assembly', 0, 6)->json('data.id');
    count_($this, 'assembly', 0, 4)->assertCreated();

    $total = fn () => (int) LineHourOutput::query()->where('line_id', $this->line->id)->where('stage_key', 'assembly')->value('quantity_out');
    expect($total())->toBe(10);

    $this->getJson("/api/v1/floor/hours?line_id={$this->line->id}&date={$this->day}")->assertOk()
        ->assertJsonPath('data.hours.0.out', 10)->assertJsonCount(3, 'data.entries');

    $this->deleteJson("/api/v1/floor/counts/{$first}")->assertNoContent();
    expect($total())->toBe(4);
});

it('counts a bundle through a stage once', function () {
    cutShirts($this);
    $prep = makeLine('P1', 'sub_assembly');
    $at = ['line_id' => $prep->id, 'bundle_code' => 'PO-1#1'];

    count_($this, 'collar', 20, 20, $at)->assertCreated();
    count_($this, 'collar', 1, 0, $at)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['bundle_code']]]);
    count_($this, 'collar', 1, 0, [...$at, 'bundle_code' => 'PO-1#9'])->assertUnprocessable();
});

it('limits a user without all lines to the assigned ones', function () {
    $other = makeLine('L2', 'sewing');
    $user = actingAsRole('supervisor', ['floor_tracking.view', 'floor_tracking.create', 'quality.view']);

    $this->getJson('/api/v1/floor/options')->assertOk()->assertJsonCount(0, 'data.lines');
    count_($this, 'assembly', 1, 0)->assertForbidden();

    LineStaff::create(['line_id' => $this->line->id, 'user_id' => $user->id]);
    $this->getJson('/api/v1/floor/options')->assertJsonCount(1, 'data.lines');
    $this->getJson("/api/v1/floor/hours?line_id={$this->line->id}&date={$this->day}")->assertOk();
    $this->getJson("/api/v1/floor/hours?line_id={$other->id}&date={$this->day}")->assertForbidden();
});

it('sets who works on a line', function () {
    $this->putJson("/api/v1/line-staff/{$this->line->id}", ['user_ids' => [$this->user->id]])->assertOk();
    expect(LineStaff::count())->toBe(1);
    $this->putJson("/api/v1/line-staff/{$this->line->id}", ['user_ids' => []])->assertOk();
    expect(LineStaff::count())->toBe(0);
});

it('routes rework back, records parts and rejects what cannot be saved', function () {
    cutShirts($this);
    feedAssembly($this, 20);
    count_($this, 'assembly', 0, 20)->assertCreated();
    $washing = makeLine('W1', 'processing');
    count_($this, 'washing', 20, 20, ['line_id' => $washing->id])->assertCreated();

    defect($this, 'rework', 1)->assertUnprocessable();
    count_($this, 'inline_qc', 20, 0)->assertCreated();

    defect($this, 'rejected', 1)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['reject_grade']]]);
    defect($this, 'repaired', 3)->assertCreated();
    $entry = defect($this, 'rework', 4)->assertCreated()->json('data.id');

    // Pieces in rework cannot be passed.
    count_($this, 'inline_qc', 0, 17)->assertUnprocessable();
    count_($this, 'inline_qc', 0, 16)->assertCreated();

    $job = $this->getJson("/api/v1/quality?date={$this->day}")->assertOk()->assertJsonPath('data.rework.0.send_to', 'Assembly')->json('data.rework.0.id');
    $result = ['passed' => 3, 'rejected' => 1, 'work_date' => $this->day, 'hour' => 11];

    $this->postJson("/api/v1/rework-jobs/{$job}/result", $result)->assertUnprocessable();
    $this->postJson("/api/v1/rework-jobs/{$job}/result", [...$result, 'passed' => 4, 'reject_grade' => 'b'])->assertUnprocessable();
    $this->postJson("/api/v1/rework-jobs/{$job}/result", [...$result, 'reject_grade' => 'b', 'parts' => [['part' => 'Sleeve', 'quantity' => 2]]])->assertOk();
    count_($this, 'inline_qc', 0, 3)->assertCreated();

    $row = collect($this->getJson("/api/v1/orders/{$this->order}/progress")->json('data'))->firstWhere('key', 'inline_qc');
    expect($row)->toMatchArray(['out' => 19, 'rejected' => 1, 'reworked' => 4, 'wip' => 0])
        ->and(DB::table('part_recoveries')->sum('quantity'))->toEqual(2);

    // Taking the entry back removes its rework and the counts it made.
    $this->deleteJson("/api/v1/quality/defects/{$entry}")->assertNoContent();
    expect(StageCount::query()->whereNotNull('defect_entry_id')->count())->toBe(0);
});

it('counts outsourced work out and back', function () {
    $stage = collect($this->getJson("/api/v1/orders/{$this->order}/stages")->json('data'))->firstWhere('key', 'washing');
    $job = ['order_id' => $this->order, 'stage_key' => 'washing', 'vendor' => 'Blue Wash', 'quantity' => 20];

    $this->postJson('/api/v1/outsourced-jobs', $job)->assertUnprocessable();
    $this->patchJson("/api/v1/orders/{$this->order}/stages/{$stage['id']}", ['outsourced' => true])->assertOk();
    $id = $this->postJson('/api/v1/outsourced-jobs', $job)->assertCreated()->json('data.id');

    // Nothing has been assembled yet.
    $this->postJson("/api/v1/outsourced-jobs/{$id}/send", ['date' => $this->day])->assertUnprocessable();

    cutShirts($this);
    feedAssembly($this, 20);
    count_($this, 'assembly', 0, 20)->assertCreated();
    count_($this, 'washing', 1, 0, ['line_id' => makeLine('W1', 'processing')->id])->assertUnprocessable();

    $this->postJson("/api/v1/outsourced-jobs/{$id}/send", ['date' => $this->day])->assertOk();
    $this->postJson("/api/v1/outsourced-jobs/{$id}/receive", ['date' => $this->day, 'received' => 21])->assertUnprocessable();
    $this->postJson("/api/v1/outsourced-jobs/{$id}/receive", ['date' => $this->day, 'received' => 15, 'rejected' => 1])->assertOk();
    $this->getJson('/api/v1/outsourced-jobs')->assertJsonPath('data.0.status', 'partly_received');
    $this->postJson("/api/v1/outsourced-jobs/{$id}/receive", ['date' => $this->day, 'received' => 4])->assertOk();
    $this->getJson('/api/v1/outsourced-jobs')->assertJsonPath('data.0.status', 'received');

    $this->deleteJson("/api/v1/outsourced-jobs/{$id}")->assertNoContent();
    expect(StageCount::query()->where('stage_key', 'washing')->count())->toBe(0);
});

it('passes or fails a final inspection from the limit', function () {
    $data = ['order_id' => $this->order, 'inspection_date' => $this->day, 'lot_quantity' => 43, 'sample_size' => 13, 'accept_limit' => 1];

    $this->postJson('/api/v1/inspections', $data)->assertUnprocessable();
    Order::query()->whereKey($this->order)->update(['status' => 'in_production']);
    $this->postJson('/api/v1/inspections', [...$data, 'sample_size' => 44])->assertUnprocessable();
    $id = $this->postJson('/api/v1/inspections', $data)->assertCreated()->json('data.id');

    $this->postJson("/api/v1/inspections/{$id}/result", ['defective' => 2])->assertOk()->assertJsonPath('data.status', 'failed');
    $this->postJson("/api/v1/inspections/{$id}/reopen")->assertOk();
    $this->postJson("/api/v1/inspections/{$id}/result", ['defective' => 1])->assertOk()->assertJsonPath('data.status', 'passed');
    $this->postJson("/api/v1/inspections/{$id}/reopen")->assertUnprocessable();
    $this->deleteJson("/api/v1/inspections/{$id}")->assertUnprocessable();
});

it('keeps the standard defect codes and seeds once', function () {
    $count = count(config('defect_codes.defaults'));
    $this->seed(ProductionModuleSeeder::class);
    expect(DefectCode::count())->toBe($count)
        ->and(DB::table('menus')->where('permission_name', 'defect_codes.view')->count())->toBe(1);

    $standard = DefectCode::where('code', 'open_seam')->value('id');
    $this->deleteJson("/api/v1/defect-codes/{$standard}")->assertUnprocessable();
    $this->postJson('/api/v1/defect-codes', ['code' => 'X', 'name' => ''])->assertUnprocessable()
        ->assertJsonStructure(['error' => ['details' => ['name', 'category', 'severity']]]);

    $own = $this->postJson('/api/v1/defect-codes', ['code' => 'LOOSE_BUTTON', 'name' => 'Loose button', 'category' => 'trim', 'severity' => 'minor'])
        ->assertSuccessful()->assertJsonPath('data.code', 'loose_button')->json('data.id');
    $this->patchJson("/api/v1/defect-codes/{$own}", ['code' => 'other', 'name' => 'Button loose'])->assertOk()->assertJsonPath('data.code', 'loose_button');
    $this->deleteJson("/api/v1/defect-codes/{$own}")->assertNoContent();
});

it('gives the floor roles their access', function () {
    $this->seed(RolesSeeder::class);
    $can = fn (string $role, string $permission) => Role::findByName($role, 'api')->hasPermissionTo($permission);

    expect($can('line_supervisor', 'floor_tracking.create'))->toBeTrue()
        ->and($can('line_supervisor', 'floor_tracking.all_lines'))->toBeFalse()
        ->and($can('quality_inspector', 'quality.create'))->toBeTrue()
        ->and($can('quality_inspector', 'floor_tracking.all_lines'))->toBeFalse()
        ->and($can('planner', 'line_staff.update'))->toBeTrue()
        ->and($can('viewer', 'floor_tracking.view'))->toBeFalse();
});
