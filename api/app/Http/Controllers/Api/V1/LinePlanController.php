<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Line;
use App\Models\LinePlan;
use App\Models\LinePlanOperation;
use App\Models\LinePlanTemplate;
use App\Models\MachineAssignment;
use App\Models\OperatorAssignment;
use App\Models\Order;
use App\Models\OrderStage;
use App\Services\LineBalancing;
use App\Services\LineSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LinePlanController extends Controller
{
    public function __construct(private readonly LineSetup $setup, private readonly LineBalancing $balancing) {}

    /**
     * Line setups
     *
     * Every order set up on a line, newest first, with the lines, orders and saved setups to choose from.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('line_plans.view');
        $filters = $request->validate(['order_id' => ['nullable', 'integer'], 'line_id' => ['nullable', 'integer']]);

        $plans = LinePlan::query()->with(['order', 'line'])
            ->when($filters['order_id'] ?? null, fn ($q, $id) => $q->where('order_id', $id))
            ->when($filters['line_id'] ?? null, fn ($q, $id) => $q->where('line_id', $id))
            ->orderByDesc('start_date')->orderByDesc('id')->limit(500)->get();

        return response()->json(['data' => [
            'default_efficiency_percent' => config('production.default_efficiency_percent'),
            'plans' => $plans->map(fn (LinePlan $p) => $this->summary($p)),
            'lines' => Line::query()->with('section')->where('is_active', true)->orderBy('code')->get()
                ->map(fn (Line $l) => ['id' => $l->id, 'code' => $l->code, 'name' => $l->name, 'stage_type' => $l->section->stage_type]),
            'orders' => Order::query()->with(['stages' => fn ($q) => $q->orderBy('sort')])->whereIn('status', ['planned', 'in_production'])->orderBy('delivery_date')->get()
                ->map(fn (Order $o) => [
                    'id' => $o->id,
                    'number' => $o->number,
                    'style_id' => $o->style_id,
                    'delivery_date' => $o->delivery_date->format('Y-m-d'),
                    'stages' => $o->stages->filter(fn (OrderStage $s) => $s->enabled && ! $s->outsourced)->values()->map(fn (OrderStage $s) => ['key' => $s->key, 'label' => $s->label, 'type' => $s->type]),
                ]),
            'templates' => LinePlanTemplate::query()->orderBy('name')->get()->map(fn (LinePlanTemplate $t) => [
                'id' => $t->id, 'name' => $t->name, 'stage_key' => $t->stage_key, 'hourly_target' => $t->hourly_target, 'efficiency_percent' => (string) $t->efficiency_percent,
            ]),
        ]]);
    }

    private function requireCalculated(): void
    {
        if (! LineSetup::calculated()) {
            throw ValidationException::withMessages(['balance' => 'Line balancing is off: the planner enters the setup. Turn on calculated line setup in the settings to use it.']);
        }
    }

    /** Set an order up on a line */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('line_plans.create');

        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'line_id' => ['required', 'integer', 'exists:lines,id'],
            'template_id' => ['nullable', 'integer', 'exists:line_plan_templates,id'],
            'stage_key' => ['required_without:template_id', 'nullable', 'string', 'max:40'],
            'hourly_target' => ['required_without:template_id', 'nullable', 'integer', 'min:1', 'max:100000'],
            'efficiency_percent' => ['nullable', 'numeric', 'between:1,150', 'decimal:0,2'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $plan = $this->setup->create($data);

        return response()->json(['data' => $this->detail($plan)], 201);
    }

    /**
     * What a quotation needs
     *
     * The machines and operators a style needs for a target, and whether the machine pool can supply them on the given days.
     */
    public function check(Request $request): JsonResponse
    {
        Gate::authorize('line_plans.view');

        $data = $request->validate([
            'style_id' => ['required', 'integer', 'exists:styles,id'],
            'stage_key' => ['required', 'string', 'max:40'],
            'hourly_target' => ['required', 'integer', 'min:1', 'max:100000'],
            'efficiency_percent' => ['nullable', 'numeric', 'between:1,150', 'decimal:0,2'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        return response()->json(['data' => $this->setup->check(
            $data['style_id'], $data['stage_key'], $data['hourly_target'],
            (string) ($data['efficiency_percent'] ?? config('production.default_efficiency_percent')), $data['start_date'], $data['end_date'],
        )]);
    }

    /** The layout of a line setup */
    public function show(LinePlan $plan): JsonResponse
    {
        Gate::authorize('line_plans.view');

        return response()->json(['data' => $this->detail($plan)]);
    }

    /** Change the target, efficiency or days of a line setup, and work out the machines and operators again */
    public function update(Request $request, LinePlan $plan): JsonResponse
    {
        Gate::authorize('line_plans.update');

        $data = $request->validate([
            'hourly_target' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'efficiency_percent' => ['sometimes', 'numeric', 'between:1,150', 'decimal:0,2'],
            'start_date' => ['sometimes', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'date_format:Y-m-d'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $plan->fill($data);

        if ($plan->end_date->lt($plan->start_date)) {
            throw ValidationException::withMessages(['end_date' => 'The end date comes before the start date.']);
        }

        $plan->save();
        $this->setup->recalculate($plan);

        return response()->json(['data' => $this->detail($plan->refresh())]);
    }

    /** Take a line setup away */
    public function destroy(LinePlan $plan): Response
    {
        Gate::authorize('line_plans.delete');
        $plan->delete();

        return response()->noContent();
    }

    /** Keep a line setup as a template */
    public function template(Request $request, LinePlan $plan): JsonResponse
    {
        Gate::authorize('line_plans.create');
        $data = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:line_plan_templates,name']]);
        $template = $this->setup->saveTemplate($plan, $data['name']);

        return response()->json(['data' => ['id' => $template->id, 'name' => $template->name]], 201);
    }

    /** Delete a saved setup */
    public function destroyTemplate(LinePlanTemplate $template): Response
    {
        Gate::authorize('line_plans.delete');
        $template->delete();

        return response()->noContent();
    }

    /** Machines and operators that can still be put on an operation on the setup's days */
    public function free(LinePlan $plan, LinePlanOperation $operation): JsonResponse
    {
        Gate::authorize('line_plans.view');
        abort_unless($operation->line_plan_id === $plan->id, 404);
        $free = $this->setup->free($operation->setRelation('plan', $plan));

        return response()->json(['data' => [
            'machines' => $free['machines']->map(fn ($m) => ['id' => $m->id, 'code' => $m->code, 'tag_number' => $m->tag_number, 'name' => $m->name]),
            'operators' => $free['operators']->map(fn ($o) => ['id' => $o->id, 'code' => $o->code, 'name' => $o->name]),
        ]]);
    }

    /** Put a machine from the pool on an operation */
    public function assignMachine(Request $request, LinePlan $plan, LinePlanOperation $operation): JsonResponse
    {
        Gate::authorize('line_plans.update');
        abort_unless($operation->line_plan_id === $plan->id, 404);

        $this->setup->assignMachine($operation, $request->validate([
            'machine_id' => ['required', 'integer', 'exists:machines,id'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]));

        return response()->json(['data' => $this->detail($plan)], 201);
    }

    /** Take a machine off an operation */
    public function unassignMachine(LinePlan $plan, MachineAssignment $assignment): JsonResponse
    {
        Gate::authorize('line_plans.update');
        abort_unless($assignment->line_plan_id === $plan->id, 404);
        $assignment->delete();

        return response()->json(['data' => $this->detail($plan)]);
    }

    /** Put an operator on an operation */
    public function assignOperator(Request $request, LinePlan $plan, LinePlanOperation $operation): JsonResponse
    {
        Gate::authorize('line_plans.update');
        abort_unless($operation->line_plan_id === $plan->id, 404);

        $data = $request->validate(['operator_id' => ['required', 'integer', 'exists:operators,id']]);
        $this->setup->assignOperator($operation, $data['operator_id']);

        return response()->json(['data' => $this->detail($plan)], 201);
    }

    /** Take an operator off an operation */
    public function unassignOperator(LinePlan $plan, OperatorAssignment $assignment): JsonResponse
    {
        Gate::authorize('line_plans.update');
        abort_unless($assignment->line_plan_id === $plan->id, 404);
        $assignment->delete();

        return response()->json(['data' => $this->detail($plan)]);
    }

    /**
     * Line balance
     *
     * Takt time, each station's cycle, the bottleneck, balance efficiency and a suggested move.
     */
    public function balance(LinePlan $plan): JsonResponse
    {
        Gate::authorize('line_plans.view');
        $this->requireCalculated();

        return response()->json(['data' => $this->balancing->balance($plan)]);
    }

    /** Move operations between stations */
    public function moveStations(Request $request, LinePlan $plan): JsonResponse
    {
        Gate::authorize('line_plans.update');
        $data = $request->validate([
            'moves' => ['required', 'array', 'min:1', 'max:200'],
            'moves.*.operation_id' => ['required', 'integer'],
            'moves.*.station_no' => ['required', 'integer', 'between:1,200'],
        ]);
        $this->requireCalculated();
        $this->balancing->assign($plan, $data['moves']);

        return response()->json(['data' => $this->balancing->balance($plan)]);
    }

    /** Operator skill matrix of a line setup */
    public function skills(LinePlan $plan): JsonResponse
    {
        Gate::authorize('line_plans.view');

        return response()->json(['data' => $this->balancing->skills($plan)]);
    }

    /** Set or clear an operator's skill level on an operation */
    public function setSkill(Request $request, LinePlan $plan): JsonResponse
    {
        Gate::authorize('line_plans.update');
        $data = $request->validate([
            'operator_id' => ['required', 'integer', 'exists:operators,id'],
            'line_plan_operation_id' => ['required', 'integer'],
            'level' => ['nullable', 'integer'],
        ]);
        $this->balancing->setSkill($plan, $data['operator_id'], $data['line_plan_operation_id'], $data['level'] ?? null);

        return response()->json(['data' => $this->balancing->skills($plan)]);
    }

    /** @return array<string, mixed> */
    private function summary(LinePlan $plan): array
    {
        return [
            'id' => $plan->id,
            'order_id' => $plan->order_id,
            'order_number' => $plan->order->number,
            'line_id' => $plan->line_id,
            'line_code' => $plan->line->code,
            'stage_key' => $plan->stage_key,
            'hourly_target' => $plan->hourly_target,
            'efficiency_percent' => (string) $plan->efficiency_percent,
            'start_date' => $plan->start_date->format('Y-m-d'),
            'end_date' => $plan->end_date->format('Y-m-d'),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(LinePlan $plan): array
    {
        $plan->load(['order', 'line']);

        return [...$this->summary($plan), 'notes' => $plan->notes, 'layout' => $this->setup->layout($plan)];
    }
}
