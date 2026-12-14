<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveLineSetupRequest;
use App\Models\LineSetupTemplate;
use App\Models\Order;
use App\Models\OrderLineSetup;
use App\Services\PlannerLineSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Line setup entered by the planner, per order. */
class LineSetupPlannerController extends Controller
{
    public function __construct(private readonly PlannerLineSetup $planner) {}

    /**
     * An order's line setups
     *
     * The lines, processes, machines and operators entered, the target per hour, the floor model, the dated moves and
     * the templates of the garment type.
     */
    public function show(Order $order): JsonResponse
    {
        Gate::authorize('line_plans.view');

        return $this->answer($order);
    }

    /**
     * Set an order up on a line
     *
     * Creates the setup, or replaces it. A saved setup changes only with a date and a reason, kept as a move. A template
     * copies its processes into the order.
     */
    public function save(SaveLineSetupRequest $request, Order $order): JsonResponse
    {
        $data = $request->validated();

        if (isset($data['template_id'])) {
            $data['processes'] = $this->planner->templateRows(LineSetupTemplate::query()->with('processes')->findOrFail($data['template_id']));
        }

        $this->planner->save($order, $data);

        return $this->answer($order);
    }

    /** Take an order off a line */
    public function destroy(OrderLineSetup $setup): Response
    {
        Gate::authorize('line_plans.delete');
        $this->planner->remove($setup);

        return response()->noContent();
    }

    /** Keep a setup as a template for its garment type */
    public function template(Request $request, OrderLineSetup $setup): JsonResponse
    {
        Gate::authorize('line_plans.create');
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('line_setup_templates', 'name')]]);
        $template = $this->planner->saveTemplate($setup, $data['name']);

        return response()->json(['data' => ['id' => $template->id, 'name' => $template->name]], 201);
    }

    /** Delete a template. Orders copied from it keep their setup. */
    public function destroyTemplate(LineSetupTemplate $template): Response
    {
        Gate::authorize('line_plans.delete');
        $template->delete();

        return response()->noContent();
    }

    /** Lines that no other open order holds on the given dates */
    public function availableLines(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('line_plans.view');
        $data = $request->validate(['start' => ['required', 'date_format:Y-m-d'], 'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start']]);

        return response()->json(['data' => $this->planner->availableLines($data['start'], $data['end'], $order->id)
            ->map(fn ($l) => ['id' => $l->id, 'code' => $l->code, 'name' => $l->name, 'machine_capacity' => $l->machine_capacity])->values()]);
    }

    /** The processes of a garment type, in order */
    public function processes(Request $request): JsonResponse
    {
        Gate::authorize('line_plans.view');
        $type = $request->validate(['garment_type' => ['required', Rule::in(array_keys(config('process_templates.defaults')))]])['garment_type'];

        return response()->json(['data' => $this->planner->processes($type)]);
    }

    /** Replace the processes of a garment type (the planner's own list) */
    public function saveProcesses(Request $request): JsonResponse
    {
        Gate::authorize('line_plans.update');
        $data = $request->validate([
            'garment_type' => ['required', Rule::in(array_keys(config('process_templates.defaults')))],
            'processes' => ['required', 'array', 'min:1', 'max:60'],
            'processes.*.process_key' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/', 'distinct'],
            'processes.*.name' => ['required', 'string', 'max:100'],
            'processes.*.complicated' => ['nullable', 'boolean'],
            'processes.*.delicate' => ['nullable', 'boolean'],
        ]);

        $this->planner->saveProcesses($data['garment_type'], $data['processes']);

        return response()->json(['data' => $this->planner->processes($data['garment_type'])]);
    }

    /** The floor model: area, lines, machines per line and the machine capacity they give */
    public function floor(): JsonResponse
    {
        Gate::authorize('line_plans.view');

        return response()->json(['data' => $this->planner->floor()]);
    }

    private function answer(Order $order): JsonResponse
    {
        $order->load('style');
        $target = $this->planner->target($order);
        $setups = $order->lineSetups()->with(['line', 'processes.machines', 'moves'])->orderBy('id')->get();

        return response()->json(['data' => [
            'order_id' => $order->id,
            'garment_type' => $order->style->garment_type,
            'processes' => $this->planner->processes($order->style->garment_type),
            'target' => $target,
            'floor' => $this->planner->floor(),
            'templates' => LineSetupTemplate::query()->where('garment_type', $order->style->garment_type)->orderBy('name')->get(['id', 'name']),
            'setups' => $setups->map(fn (OrderLineSetup $s) => [
                'id' => $s->id,
                'line_id' => $s->line_id,
                'line_code' => $s->line->code,
                'start_date' => $s->start_date->format('Y-m-d'),
                'end_date' => $s->end_date->format('Y-m-d'),
                'target_override' => $s->target_override,
                'target_per_hour' => $s->target_override ?? $target['rounded'],
                'machines' => (int) $s->processes->sum(fn ($p) => $p->machines->sum('quantity')),
                'machine_capacity' => $s->line->machine_capacity ?? $this->planner->floor()['machines_per_line'],
                'processes' => $s->processes->map(fn ($p) => [
                    'process_key' => $p->process_key, 'name' => $p->name, 'complicated' => $p->complicated, 'delicate' => $p->delicate, 'operators' => $p->operators,
                    'machines' => $p->machines->map(fn ($m) => ['machine_type' => $m->machine_type, 'quantity' => $m->quantity])->values(),
                ])->values(),
                'moves' => $s->moves->sortByDesc('effective_from')->values()->map(fn ($m) => [
                    'effective_from' => $m->effective_from->format('Y-m-d'), 'reason' => $m->reason, 'before' => $m->before, 'after' => $m->after,
                ]),
            ])->values(),
        ]]);
    }
}
