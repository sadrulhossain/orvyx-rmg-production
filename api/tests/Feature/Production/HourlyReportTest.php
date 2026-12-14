<?php

use App\Models\HourlyCount;
use App\Models\Machine;
use App\Models\Order;
use App\Support\Settings;

beforeEach(function () {
    $this->f = orderFixtures();
    actingAsRole('planner_t', [...productionPermissions(), 'line_plans.view', 'line_plans.create', 'line_plans.update', 'line_plans.delete', 'floor_tracking.view', 'floor_tracking.create', 'floor_tracking.delete', 'floor_tracking.all_lines']);
    $this->lines = array_map(fn (int $i) => makeLine("L{$i}", 'sewing', 10), range(1, 5));
    $this->order = makeOrder($this, $this->f, [[$this->f['red'], $this->f['m'], 50000]], 'PO-H');
    $this->patchJson("/api/v1/orders/{$this->order}/status", ['status' => 'confirmed'])->assertOk();
    $this->setups = [];

    // Five lines over 15 days, 2026-12-20 to 2027-01-03: 10000 pieces each.
    foreach ($this->lines as $line) {
        $this->setups[] = $this->putJson("/api/v1/orders/{$this->order}/line-setup", [
            'line_id' => $line->id, 'start_date' => '2026-12-20', 'end_date' => '2027-01-03', 'processes' => [['process_key' => 'cuff', 'operators' => 2]],
        ])->assertOk()->json('data.setups.'.count($this->setups).'.id');
    }
});

function enter(object $test, int $line, string $date, int $hour, int $quantity)
{
    return $test->postJson('/api/v1/hourly-counts', ['order_id' => $test->order, 'line_id' => $line, 'work_date' => $date, 'hour' => $hour, 'quantity' => $quantity]);
}

it('protects the hourly report endpoints', function () {
    actingAsRole('nobody');
    $this->getJson('/api/v1/hourly-report')->assertForbidden();
    $this->getJson('/api/v1/hourly-report/daily?date=2026-12-20')->assertForbidden();
    $this->postJson('/api/v1/hourly-counts', [])->assertForbidden();
    auth()->forgetGuards();
    $this->getJson('/api/v1/hourly-report')->assertUnauthorized();
});

it('shows the shift as columns with breaks and overtime', function () {
    $calendar = $this->getJson('/api/v1/hourly-report')->assertOk()->json('data.calendar');
    $kinds = array_column($calendar, 'kind', 'hour');

    expect(array_keys($kinds))->toBe(range(8, 19))
        ->and($kinds[13])->toBe('break')
        ->and($kinds[16])->toBe('break')
        ->and($kinds[8])->toBe('regular')
        ->and($kinds[18])->toBe('overtime')
        ->and(collect($kinds)->where(fn ($k) => $k === 'regular'))->toHaveCount(8);
});

it('works out the figures under the report after 2 days and 1 hour', function () {
    // 17 regular hours, 320 pieces: day 1 = 8 hours, day 2 = 8 hours, day 3 = 1 hour.
    $regular = [8, 9, 10, 11, 12, 14, 15, 17];
    $made = [20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 0];
    $n = 0;

    foreach (['2026-12-20' => $regular, '2026-12-21' => $regular, '2026-12-22' => [8]] as $date => $hours) {
        foreach ($hours as $hour) {
            enter($this, $this->lines[0]->id, $date, $hour, $made[$n++])->assertCreated();
        }
    }

    // 16 hours of 20 = 320 and one hour of nothing typed yet: 17 hours spent.
    $summary = $this->getJson("/api/v1/hourly-report/{$this->setups[0]}")->assertOk()
        ->assertJsonCount(15, 'data.days')
        ->json('data.summary');

    expect($summary)->toMatchArray([
        'expected' => 10000, 'total_output' => 320, 'remaining' => 9680, 'total_hours' => 120, 'hours_spent' => 17, 'remaining_hours' => 103,
        'target_per_hour' => '83.33', 'current_per_hour' => '18.82', 'required_per_hour' => '93.98',
    ]);
});

it('counts overtime output but never overtime hours', function () {
    $line = $this->lines[1]->id;

    // 780 pieces in 8 regular hours and 2 overtime hours.
    foreach ([8, 9, 10, 11, 12, 14, 15, 17] as $hour) {
        enter($this, $line, '2026-12-20', $hour, 90)->assertCreated();
    }
    enter($this, $line, '2026-12-20', 18, 30)->assertCreated()->assertJsonPath('data.days.0.total', 750);
    enter($this, $line, '2026-12-20', 19, 30)->assertCreated();

    $summary = $this->getJson("/api/v1/hourly-report/{$this->setups[1]}")->json('data.summary');
    expect($summary)->toMatchArray(['total_output' => 780, 'hours_spent' => 8, 'current_per_hour' => '97.50']);
    expect(HourlyCount::where('line_id', $line)->where('overtime', true)->count())->toBe(2);
});

it('refuses a break, an hour outside the shift, a day outside the setup and a line not on the order', function () {
    $line = $this->lines[0]->id;

    enter($this, $line, '2026-12-20', 13, 10)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['hour']]]);
    enter($this, $line, '2026-12-20', 21, 10)->assertUnprocessable();
    enter($this, $line, '2026-12-19', 8, 10)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['work_date']]]);
    enter($this, makeLine('L9', 'sewing')->id, '2026-12-20', 8, 10)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['line_id']]]);

    // Entering the hour again replaces it.
    enter($this, $line, '2026-12-20', 8, 10)->assertCreated();
    enter($this, $line, '2026-12-20', 8, 25)->assertCreated();
    expect(HourlyCount::where('line_id', $line)->count())->toBe(1)->and(HourlyCount::first()->quantity)->toBe(25);
});

it('shows all lines side by side for a day with a total', function () {
    foreach ([[0, 100], [1, 70], [2, 80], [3, 60], [4, 60]] as [$i, $pieces]) {
        enter($this, $this->lines[$i]->id, '2026-12-21', 9, $pieces)->assertCreated();
    }

    $this->getJson('/api/v1/hourly-report/daily?date=2026-12-21')->assertOk()
        ->assertJsonCount(5, 'data.lines')
        ->assertJsonPath('data.total', 370)
        ->assertJsonPath('data.lines.0.cells.9', 100);
});

it('keeps what a later learning phase needs with every count', function () {
    Machine::create(['code' => 'M1', 'name' => 'M1', 'machine_type' => 'Machine A']);
    $this->putJson("/api/v1/orders/{$this->order}/line-setup", [
        'line_id' => $this->lines[0]->id, 'start_date' => '2026-12-20', 'end_date' => '2027-01-03',
        'processes' => [['process_key' => 'cuff', 'operators' => 2, 'machines' => [['machine_type' => 'Machine A', 'quantity' => 1]]]],
        'effective_from' => '2026-12-20', 'reason' => 'Added a machine',
    ])->assertOk();

    enter($this, $this->lines[0]->id, '2026-12-22', 9, 40)->assertCreated();

    $count = HourlyCount::firstOrFail();
    expect($count->garment_type)->toBe('woven_shirt')
        ->and($count->day_number)->toBe(3)
        ->and($count->machines_planned)->toBe(1)
        ->and($count->line_id)->toBe($this->lines[0]->id);
});

it('lets the planner mark a finished order as abnormal', function () {
    $this->patchJson("/api/v1/orders/{$this->order}/abnormal", ['is_abnormal' => true])->assertUnprocessable();
    Order::whereKey($this->order)->update(['status' => 'closed']);
    $this->patchJson("/api/v1/orders/{$this->order}/abnormal", ['is_abnormal' => true])->assertOk()->assertJsonPath('data.is_abnormal', true);
    expect(Settings::get('production_hours_per_day'))->toBe(8);
});
