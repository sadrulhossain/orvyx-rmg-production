<?php

namespace App\Services;

use App\Models\Line;
use App\Models\LinePlan;
use App\Models\LinePlanOperation;
use App\Models\LinePlanTemplate;
use App\Models\Machine;
use App\Models\MachineAssignment;
use App\Models\OperationBreakdown;
use App\Models\Operator;
use App\Models\OperatorAssignment;
use App\Models\Order;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sets an order up on a line: the machines and operators each operation needs, the people who support them,
 * and the machines and operators assigned from the pool. A machine or an operator cannot be on two active
 * orders on the same days.
 */
class LineSetup
{
    /** Orders whose lines are still in use. */
    private const ACTIVE = ['planned', 'in_production'];

    public function __construct(private readonly ProcessTemplates $templates) {}

    /** The machines-needed calculation, the efficiency percent and the manpower ratios apply only when the setting is on. */
    public static function calculated(): bool
    {
        return (bool) Settings::get('calculated_line_setup');
    }

    /**
     * Machines for one operation: ceil(SMV x pieces an hour / (60 x efficiency)), in whole numbers so rounding
     * cannot move it.
     */
    public static function required(string $smv, int $hourlyTarget, string $efficiencyPercent): int
    {
        $minutes = (int) round((float) $smv * 1000);
        $efficiency = (int) round((float) $efficiencyPercent * 100);

        if ($minutes < 1 || $hourlyTarget < 1 || $efficiency < 1) {
            return 0;
        }

        $top = $minutes * $hourlyTarget * 10000;
        $bottom = 60 * 1000 * $efficiency;

        return intdiv($top + $bottom - 1, $bottom);
    }

    /**
     * Helpers, quality checkers and supervisors from the client's ratios.
     *
     * @return array{helpers: int, quality_checkers: int, supervisors: int}
     */
    public static function support(int $operators): array
    {
        if (! self::calculated()) {
            return ['helpers' => 0, 'quality_checkers' => 0, 'supervisors' => 0];
        }

        /** @var array{helper_percent: int, quality_percent: int, supervisors: int} $rules */
        $rules = Settings::get('manpower_rules');

        return [
            'helpers' => intdiv($operators * (int) $rules['helper_percent'] + 99, 100),
            'quality_checkers' => intdiv($operators * (int) $rules['quality_percent'] + 99, 100),
            'supervisors' => $operators > 0 ? (int) $rules['supervisors'] : 0,
        ];
    }

    /**
     * The operations of an order's stage as the style's breakdown lists them.
     *
     * @return list<array{operation_id: int|null, sequence: int, name: string, machine_type: string|null, smv: string}>
     */
    public function breakdown(int $styleId, string $stageKey): array
    {
        return OperationBreakdown::query()->with('operation')->where('style_id', $styleId)->where('stage_key', $stageKey)
            ->orderBy('sequence')->orderBy('id')->get()
            ->map(fn (OperationBreakdown $b) => [
                'operation_id' => $b->operation_id,
                'sequence' => $b->sequence,
                'name' => $b->operation->name,
                'machine_type' => $b->operation->machine_type,
                'smv' => (string) $b->smv,
            ])->all();
    }

    /**
     * What a quotation needs to know: the machines a style needs at a target, and whether the pool can supply them
     * on the given days.
     *
     * @return array<string, mixed>
     */
    public function check(int $styleId, string $stageKey, int $target, string $efficiency, string $start, string $end): array
    {
        if (! self::calculated()) {
            return ['operations' => 0, 'machine_types' => collect(), 'operators' => 0, 'support' => self::support(0), 'enough' => false, 'calculated' => false];
        }

        $operations = $this->breakdown($styleId, $stageKey);
        $needs = [];
        $operators = 0;

        foreach ($operations as $op) {
            $count = self::required($op['smv'], $target, $efficiency);
            $operators += $count;

            if ($op['machine_type'] !== null) {
                $needs[$op['machine_type']] = ($needs[$op['machine_type']] ?? 0) + $count;
            }
        }

        $types = collect($needs)->map(function (int $required, string $type) use ($start, $end): array {
            $pool = Machine::query()->where('machine_type', $type)->where('is_active', true)->where('status', 'available');
            $busy = MachineAssignment::query()->whereIn('machine_id', (clone $pool)->select('id'))->tap(fn (Builder $q) => $this->overlapping($q, $start, $end))
                ->distinct()->count('machine_id');
            $free = (clone $pool)->count() - $busy;

            return ['machine_type' => $type, 'required' => $required, 'free' => $free, 'short' => max(0, $required - $free)];
        })->values();

        return [
            'operations' => count($operations),
            'machine_types' => $types,
            'operators' => $operators,
            'support' => self::support($operators),
            'enough' => $operations !== [] && $types->every(fn (array $t) => $t['short'] === 0),
        ];
    }

    /**
     * Sets an order up on a line, from the style's operations or from a saved setup.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): LinePlan
    {
        return DB::transaction(function () use ($data): LinePlan {
            $order = Order::query()->lockForUpdate()->findOrFail($data['order_id']);
            $line = Line::query()->with('section')->findOrFail($data['line_id']);
            $template = isset($data['template_id']) ? LinePlanTemplate::query()->with('operations')->findOrFail($data['template_id']) : null;
            $stageKey = $template->stage_key ?? $data['stage_key'];

            if (! in_array($order->status, self::ACTIVE, true)) {
                $this->refuse('order_id', 'Plan the order before setting up its line.');
            }

            $stage = $this->templates->active($order)[$stageKey] ?? null;

            if ($stage === null || $stage->outsourced) {
                $this->refuse('stage_key', 'This order does not do that stage in the factory.');
            }

            if (! $line->is_active || $line->section->stage_type !== $stage->type) {
                $this->refuse('line_id', 'Choose an active line of a section that does this kind of work.');
            }

            if (LinePlan::query()->where(['order_id' => $order->id, 'line_id' => $line->id, 'stage_key' => $stageKey])->exists()) {
                $this->refuse('line_id', 'This order is already set up on this line for this stage.');
            }

            $rows = $template !== null
                ? $template->operations->map(fn ($o) => ['operation_id' => $o->operation_id, 'sequence' => $o->sequence, 'name' => $o->name, 'machine_type' => $o->machine_type, 'smv' => (string) $o->smv])->all()
                : $this->breakdown($order->style_id, $stageKey);

            if ($rows === []) {
                $this->refuse('stage_key', 'The style has no operation breakdown for this stage.');
            }

            $plan = LinePlan::query()->create([
                'order_id' => $order->id,
                'line_id' => $line->id,
                'stage_key' => $stageKey,
                'hourly_target' => (int) ($data['hourly_target'] ?? $template?->hourly_target),
                'efficiency_percent' => (string) ($data['efficiency_percent'] ?? $template->efficiency_percent ?? config('production.default_efficiency_percent')),
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'notes' => $data['notes'] ?? null,
            ]);

            $n = 0;

            foreach ($rows as $row) {
                $plan->operations()->create([...$row, 'station_no' => ++$n]);
            }

            $this->recalculate($plan);

            return $plan;
        });
    }

    /** Works out the machines and operators each operation needs at the plan's target and efficiency. */
    public function recalculate(LinePlan $plan): void
    {
        if (! self::calculated()) {
            return;
        }

        foreach ($plan->operations()->get() as $op) {
            $count = self::required((string) $op->smv, $plan->hourly_target, (string) $plan->efficiency_percent);
            $op->update(['machines_required' => $op->machine_type === null ? 0 : $count, 'operators_required' => $count]);
        }
    }

    /** Keeps the setup of an order on a line as a template for similar styles. */
    public function saveTemplate(LinePlan $plan, string $name): LinePlanTemplate
    {
        return DB::transaction(function () use ($plan, $name): LinePlanTemplate {
            $template = LinePlanTemplate::query()->create([
                'name' => $name, 'stage_key' => $plan->stage_key, 'hourly_target' => $plan->hourly_target, 'efficiency_percent' => $plan->efficiency_percent,
            ]);

            foreach ($plan->operations as $op) {
                $template->operations()->create($op->only(['operation_id', 'sequence', 'name', 'machine_type', 'smv']));
            }

            return $template;
        });
    }

    /** @param  array{machine_id: int, start_date?: string|null, end_date?: string|null}  $data */
    public function assignMachine(LinePlanOperation $op, array $data): MachineAssignment
    {
        return DB::transaction(function () use ($op, $data): MachineAssignment {
            $plan = LinePlan::query()->lockForUpdate()->findOrFail($op->line_plan_id);
            $machine = Machine::query()->lockForUpdate()->findOrFail($data['machine_id']);
            $start = $data['start_date'] ?? $plan->start_date->format('Y-m-d');
            $end = $data['end_date'] ?? $plan->end_date->format('Y-m-d');

            if ($end < $start) {
                $this->refuse('end_date', 'The end date comes before the start date.');
            }

            if ($op->machine_type === null) {
                $this->refuse('machine_id', 'This operation is done by hand and uses no machine.');
            }

            if (! $machine->is_active || $machine->status !== 'available') {
                $this->refuse('machine_id', 'This machine is not available.');
            }

            if ($machine->machine_type !== $op->machine_type) {
                $this->refuse('machine_id', "This operation needs a {$op->machine_type} machine.");
            }

            if ($op->machineAssignments()->count() >= $op->machines_required) {
                $this->refuse('machine_id', "All {$op->machines_required} machines for this operation are assigned.");
            }

            $clash = MachineAssignment::query()->with('plan.order')->where('machine_id', $machine->id)->tap(fn (Builder $q) => $this->overlapping($q, $start, $end))->first();

            if ($clash !== null) {
                $this->refuse('machine_id', "{$machine->code} is already on order {$clash->plan->order->number} from {$clash->start_date->format('Y-m-d')} to {$clash->end_date->format('Y-m-d')}.");
            }

            return $op->machineAssignments()->create(['line_plan_id' => $plan->id, 'machine_id' => $machine->id, 'start_date' => $start, 'end_date' => $end]);
        });
    }

    public function assignOperator(LinePlanOperation $op, int $operatorId): OperatorAssignment
    {
        return DB::transaction(function () use ($op, $operatorId): OperatorAssignment {
            $plan = LinePlan::query()->lockForUpdate()->findOrFail($op->line_plan_id);
            $operator = Operator::query()->lockForUpdate()->findOrFail($operatorId);

            if (! $operator->is_active) {
                $this->refuse('operator_id', 'This operator is not active.');
            }

            if ($op->operatorAssignments()->count() >= $op->operators_required) {
                $this->refuse('operator_id', "All {$op->operators_required} operators for this operation are assigned.");
            }

            $clash = OperatorAssignment::query()->with('plan.order')->where('operator_id', $operator->id)
                ->whereHas('plan', fn (Builder $q) => $this->planOverlap($q, $plan->start_date->format('Y-m-d'), $plan->end_date->format('Y-m-d')))->first();

            if ($clash !== null) {
                $this->refuse('operator_id', "{$operator->name} is already on order {$clash->plan->order->number} from {$clash->plan->start_date->format('Y-m-d')} to {$clash->plan->end_date->format('Y-m-d')}.");
            }

            return $op->operatorAssignments()->create(['line_plan_id' => $plan->id, 'operator_id' => $operator->id]);
        });
    }

    /**
     * Machines and operators that can still be put on an operation: right type, available, and free on the plan's days.
     *
     * @return array{machines: Collection<int, Machine>, operators: Collection<int, Operator>}
     */
    public function free(LinePlanOperation $op): array
    {
        $plan = $op->plan;
        $start = $plan->start_date->format('Y-m-d');
        $end = $plan->end_date->format('Y-m-d');

        $busyMachines = MachineAssignment::query()->tap(fn (Builder $q) => $this->overlapping($q, $start, $end))->select('machine_id');
        $busyOperators = OperatorAssignment::query()->whereHas('plan', fn (Builder $q) => $this->planOverlap($q, $start, $end))->select('operator_id');

        return [
            'machines' => $op->machine_type === null ? new Collection : Machine::query()->where('machine_type', $op->machine_type)->where('is_active', true)->where('status', 'available')
                ->whereNotIn('id', $busyMachines)->orderBy('code')->limit(200)->get(),
            'operators' => Operator::query()->where('is_active', true)->whereNotIn('id', $busyOperators)->orderBy('name')->limit(200)->get(),
        ];
    }

    /**
     * The layout: operations in sequence with their machines and operators, and the people around them.
     *
     * @return array<string, mixed>
     */
    public function layout(LinePlan $plan): array
    {
        $plan->load(['operations.machineAssignments.machine', 'operations.operatorAssignments.operator']);

        $operations = $plan->operations->map(fn (LinePlanOperation $op) => [
            'id' => $op->id,
            'sequence' => $op->sequence,
            'name' => $op->name,
            'machine_type' => $op->machine_type,
            'smv' => (string) $op->smv,
            'machines_required' => $op->machines_required,
            'operators_required' => $op->operators_required,
            'machines' => $op->machineAssignments->map(fn (MachineAssignment $a) => [
                'id' => $a->id, 'machine_id' => $a->machine_id, 'code' => $a->machine->code, 'tag_number' => $a->machine->tag_number,
                'start_date' => $a->start_date->format('Y-m-d'), 'end_date' => $a->end_date->format('Y-m-d'),
            ])->values(),
            'operators' => $op->operatorAssignments->map(fn (OperatorAssignment $a) => ['id' => $a->id, 'operator_id' => $a->operator_id, 'code' => $a->operator->code, 'name' => $a->operator->name])->values(),
        ])->values();

        $operators = (int) $operations->sum('operators_required');

        return [
            'operations' => $operations,
            'machines_required' => (int) $operations->sum('machines_required'),
            'machines_assigned' => (int) $operations->sum(fn (array $o) => count($o['machines'])),
            'operators_required' => $operators,
            'operators_assigned' => (int) $operations->sum(fn (array $o) => count($o['operators'])),
            'support' => self::support($operators),
            'complete' => $operations->every(fn (array $o) => count($o['machines']) >= $o['machines_required'] && count($o['operators']) >= $o['operators_required']),
        ];
    }

    /**
     * Assignments on the same days, on orders that still use their lines.
     *
     * @param  Builder<MachineAssignment>  $query
     */
    private function overlapping(Builder $query, string $start, string $end): void
    {
        $query->where('start_date', '<=', $end)->where('end_date', '>=', $start)
            ->whereHas('plan.order', fn (Builder $q) => $q->whereIn('status', self::ACTIVE));
    }

    /**
     * @param  Builder<LinePlan>  $query
     */
    private function planOverlap(Builder $query, string $start, string $end): void
    {
        $query->where('start_date', '<=', $end)->where('end_date', '>=', $start)
            ->whereHas('order', fn (Builder $q) => $q->whereIn('status', self::ACTIVE));
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
