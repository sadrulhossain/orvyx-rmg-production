<?php

use App\Models\HourlyCount;
use App\Models\Order;
use App\Services\Learning;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->f = orderFixtures();
    actingAsRole('planner', [...orderPermissions(), 'line_plans.view', 'line_plans.update']);
});

/**
 * A finished order of 10000 pieces on one line for 15 days with 40 machines (2 on the cuff): 80 pieces the first day,
 * 190 the second, then 84 an hour.
 */
function finishedOrder(object $test, string $number = 'PO-L1', bool $abnormal = false): int
{
    $id = makeOrder($test, $test->f, [[$test->f['red'], $test->f['m'], 10000]], $number);
    Order::findOrFail($id)->forceFill(['status' => 'delivered', 'is_abnormal' => $abnormal])->save();
    $line = makeLine("L-{$number}", 'sewing')->id;
    $now = ['created_at' => now(), 'updated_at' => now()];
    $setup = DB::table('order_line_setups')->insertGetId(['order_id' => $id, 'line_id' => $line, 'start_date' => '2026-11-01', 'end_date' => '2026-11-15', ...$now]);

    foreach ([['cuff', 'Cuff', 2], ['body', 'Body', 38]] as $i => [$key, $name, $machines]) {
        $process = DB::table('order_line_setup_processes')->insertGetId(['order_line_setup_id' => $setup, 'sequence' => $i + 1, 'process_key' => $key, 'name' => $name, 'operators' => $machines, ...$now]);
        DB::table('order_line_setup_machines')->insert(['order_line_setup_process_id' => $process, 'machine_type' => 'Lockstitch', 'quantity' => $machines, ...$now]);
    }

    $days = [array_fill(0, 8, 10), [...array_fill(0, 7, 24), 22], ...array_fill(0, 3, array_fill(0, 8, 84))];

    foreach ($days as $d => $hours) {
        foreach ($hours as $h => $quantity) {
            HourlyCount::query()->create([
                'order_id' => $id, 'line_id' => $line, 'garment_type' => 'woven_shirt', 'work_date' => Carbon::parse('2026-11-01')->addDays($d)->format('Y-m-d'),
                'day_number' => $d + 1, 'hour' => 8 + $h, 'quantity' => $quantity,
            ]);
        }
    }

    return $id;
}

it('requires authentication and permission', function () {
    actingAsRole('nobody');
    $this->getJson('/api/v1/planner-values?garment_type=woven_shirt')->assertForbidden();
    $this->putJson('/api/v1/planner-values', ['garment_type' => 'woven_shirt', 'kind' => 'rate', 'value' => 80])->assertForbidden();

    auth()->forgetGuards();
    $this->getJson('/api/v1/planner-values?garment_type=woven_shirt')->assertUnauthorized();
});

it('suggests nothing without data', function () {
    $id = makeOrder($this, $this->f, [[$this->f['red'], $this->f['m'], 100]]);

    $this->getJson("/api/v1/orders/{$id}/suggestions")->assertOk()->assertJsonPath('data.lines', null)->assertJsonPath('data.setups', []);
    $this->getJson('/api/v1/planner-values?garment_type=woven_shirt')->assertOk()->assertJsonPath('data.rate', null)->assertJsonPath('data.mmp', []);
});

it('learns the rate, the machine-minutes and the ramp from a finished order', function () {
    $id = finishedOrder($this);
    $values = app(Learning::class)->values('woven_shirt');

    expect($values['rate']['value'])->toEqual(84)
        ->and($values['rate']['orders'])->toBe(1)
        // The sample line: 40 machines at 84 an hour.
        ->and(round(array_sum(array_column($values['mmp'], 'value')), 2))->toBe(28.57)
        ->and(round($values['mmp']['cuff']['value'], 2))->toBe(1.43)
        ->and(round($values['ramp'][1]['value'], 1))->toBe(12.0)
        ->and(round($values['ramp'][2]['value'], 1))->toBe(28.5);

    $setup = Order::findOrFail($id)->lineSetups()->with('processes.machines')->firstOrFail();
    $at = app(Learning::class)->processes($values, $setup, 100);

    // 2.38 machines rounded up; the cuff holds the line to 84 an hour.
    expect($at['processes'][0])->toMatchArray(['name' => 'Cuff', 'allocated' => 2, 'needed' => 3, 'difference' => 1, 'balance' => 1.5, 'capacity' => 84.0])
        ->and($at['capacity'])->toBe(84.0);

    $this->putJson('/api/v1/planner-values', ['garment_type' => 'woven_shirt', 'kind' => 'smv', 'subject' => 'cuff', 'value' => 1])->assertOk();
    $timed = app(Learning::class)->processes(app(Learning::class)->values('woven_shirt'), $setup, 100)['processes'][0];
    // 2286 pieces x 1 minute / (2 operators x 40 hours x 60); one minute against 1.43 machine-minutes.
    expect($timed['efficiency'])->toBe(47.6)->and($timed['observed_efficiency'])->toBe(70.0);

    $this->getJson("/api/v1/orders/{$id}/suggestions")->assertOk()
        ->assertJsonPath('data.setups.0.cumulative.0.actual', 80)
        ->assertJsonPath('data.setups.0.cumulative.1.actual', 270)
        ->assertJsonPath('data.lines.chosen', 1);
});

it('leaves an abnormal order out', function () {
    finishedOrder($this, 'PO-L2', abnormal: true);

    expect(app(Learning::class)->values('woven_shirt')['rate'])->toBeNull();
});

it('takes a typed value over the learned one', function () {
    $put = fn (array $data) => $this->putJson('/api/v1/planner-values', ['garment_type' => 'woven_shirt', ...$data])->assertOk();

    $put(['kind' => 'rate', 'value' => 80]);
    $put(['kind' => 'smv', 'subject' => 'cuff', 'value' => 1.0]);
    $put(['kind' => 'mmp', 'subject' => 'cuff', 'value' => 1.25])->assertJsonPath('data.mmp.0.orders', 0);

    $values = app(Learning::class)->values('woven_shirt');
    // 50000 pieces in 15 days of 8 hours at 80 an hour: 5 lines make 48000.
    expect(app(Learning::class)->lines($values, 50000, 15, 8))->toMatchArray(['lines_needed' => 5.21, 'lines_with_ramp' => null, 'orders' => 0]);

    $put(['kind' => 'rate', 'value' => null])->assertJsonPath('data.rate', null);
});
