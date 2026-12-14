<?php

use App\Models\Alert;
use App\Models\LineAllocation;
use App\Models\LineStaff;
use App\Models\Order;
use App\Models\OrderPlan;
use App\Notifications\AlertDigest;
use App\Services\Alerts;
use App\Services\Analytics;
use App\Support\Settings;
use Database\Seeders\ProductionModuleSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->f = orderFixtures();
    $this->seed(ProductionModuleSeeder::class);
    $this->user = actingAsRole('planner_t', [
        ...productionPermissions(),
        'floor_tracking.view', 'floor_tracking.create', 'floor_tracking.all_lines', 'quality.create',
        'analytics.view', 'planner_list.view', 'notifications.view', 'material_readiness.create',
    ]);
    $this->order = plannedOrder($this);
    $this->line = makeLine('L1', 'sewing', 10);
    $this->day = Analytics::today();
    // Needed today, so the shortage falls inside the warning window.
    OrderPlan::query()->where('order_id', $this->order)->update(['material_need_by' => $this->day]);

    // Only assembly and the end-of-line check, so assembly has no feeder to wait for.
    Order::find($this->order)->stages()->whereNotIn('key', ['assembly', 'inline_qc'])->update(['enabled' => false]);
    LineAllocation::create([
        'order_id' => $this->order, 'line_id' => $this->line->id, 'stage_key' => 'assembly', 'start_date' => $this->day,
        'end_date' => $this->day, 'quantity' => 43, 'smv' => '12', 'workers' => 10, 'efficiency_percent' => 60, 'hourly_target' => 30,
    ]);
});

function liveCount(object $test, string $stage, int $hour, int $in, int $out): void
{
    $test->postJson('/api/v1/floor/counts', [
        'line_id' => $test->line->id, 'order_id' => $test->order, 'stage_key' => $stage,
        'work_date' => $test->day, 'hour' => $hour, 'quantity_in' => $in, 'quantity_out' => $out,
    ])->assertCreated();
}

it('protects the live figures, the planner list and alerts', function () {
    actingAsRole('nobody');

    foreach (['analytics', "analytics/lines/{$this->line->id}", 'planner-list', 'alerts'] as $path) {
        $this->getJson("/api/v1/{$path}")->assertForbidden();
    }

    $this->postJson('/api/v1/alerts/read')->assertForbidden();

    auth()->forgetGuards();
    $this->getJson('/api/v1/analytics')->assertUnauthorized();
});

it('works out output against target, the required rate and defects from the hours worked', function () {
    liveCount($this, 'assembly', 9, 43, 20);
    liveCount($this, 'assembly', 10, 0, 20);
    liveCount($this, 'inline_qc', 10, 40, 36);
    $this->postJson('/api/v1/quality/defects', [
        'line_id' => $this->line->id, 'order_id' => $this->order, 'stage_key' => 'inline_qc', 'work_date' => $this->day, 'hour' => 10,
        'defect_code' => 'open_seam', 'quantity' => 4, 'action' => 'rejected', 'reject_grade' => 'b',
    ])->assertCreated();

    // 40 of 60 expected; 4 defects in 36 passed + 4 rejected.
    $line = $this->getJson('/api/v1/analytics')->assertOk()->assertJsonPath('data.date', $this->day)->json('data.sections.0.lines.0');
    expect($line)->toMatchArray(['output' => 40, 'expected' => 60, 'behind' => true, 'hours_worked' => 2, 'checked' => 40, 'defects' => 4])
        ->and($line['attainment'])->toEqual(66.7)
        ->and($line)->toHaveKeys(['current_per_hour', 'required_per_hour'])->not->toHaveKey('efficiency')
        ->and($line['dhu'])->toEqual(10)
        ->and($line['right_first_time'])->toEqual(90);

    expect($this->getJson("/api/v1/analytics/lines/{$this->line->id}")->assertOk()->json('data'))->toBe([
        ['hour' => 9, 'output' => 20, 'target' => 30],
        ['hour' => 10, 'output' => 20, 'target' => 30],
    ]);
});

it('shows a user without all lines only their own', function () {
    $other = makeLine('L2', 'sewing');
    $user = actingAsRole('supervisor', ['analytics.view']);

    $this->getJson('/api/v1/analytics')->assertOk()->assertJsonCount(0, 'data.sections');
    LineStaff::create(['line_id' => $this->line->id, 'user_id' => $user->id]);
    $this->getJson('/api/v1/analytics')->assertJsonCount(1, 'data.sections.0.lines');
    $this->getJson("/api/v1/analytics/lines/{$other->id}")->assertForbidden();
});

it('lists what the planner has to act on', function () {
    Order::query()->whereKey($this->order)->update(['delivery_date' => '2026-01-01']);
    liveCount($this, 'assembly', 9, 43, 5);

    $items = collect($this->getJson('/api/v1/planner-list')->assertOk()->json('data'));

    expect($items->pluck('kind')->unique()->values()->all())->toContain('late', 'shortage', 'overrun', 'bottleneck')
        ->and($items->first()['urgent'])->toBeTrue();
});

it('alerts once on a line behind target and on shortages, and emails when set', function () {
    Notification::fake();
    liveCount($this, 'assembly', 9, 43, 10);
    liveCount($this, 'assembly', 10, 0, 10);

    expect(app(Alerts::class)->send())->toBeGreaterThan(0);
    expect(app(Alerts::class)->send())->toBe(0);
    Notification::assertNothingSent();

    $alerts = $this->getJson('/api/v1/alerts')->assertOk();
    expect(collect($alerts->json('data.alerts'))->pluck('path')->unique()->sort()->values()->all())->toBe(['/live', '/shortages']);
    $this->postJson('/api/v1/alerts/read')->assertOk()->assertJsonPath('data.unread', 0);

    Settings::set(['alert_emails' => true]);
    Alert::query()->delete();
    app(Alerts::class)->send();
    Notification::assertSentTo($this->user, AlertDigest::class);
});

it('gives the default roles their live figures', function () {
    $this->seed(RolesSeeder::class);
    $can = fn (string $role, string $permission) => Role::findByName($role, 'api')->hasPermissionTo($permission);

    expect($can('viewer', 'analytics.view'))->toBeTrue()
        ->and($can('viewer', 'notifications.view'))->toBeFalse()
        ->and($can('planner', 'planner_list.view'))->toBeTrue()
        ->and($can('line_supervisor', 'notifications.view'))->toBeTrue()
        ->and($can('line_supervisor', 'planner_list.view'))->toBeFalse();
});
