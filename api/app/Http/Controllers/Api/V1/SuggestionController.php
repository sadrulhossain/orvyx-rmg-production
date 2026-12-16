<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderLineSetup;
use App\Models\PlannerValue;
use App\Models\Quotation;
use App\Services\Learning;
use App\Services\PlannerLineSetup;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Suggestions learned from finished orders. They never block what the planner chooses. */
class SuggestionController extends Controller
{
    public function __construct(private readonly Learning $learning, private readonly PlannerLineSetup $planner) {}

    /** Suggestions for an order's line setups */
    public function order(Order $order): JsonResponse
    {
        Gate::authorize('line_plans.view');

        $type = (string) $order->load('style')->style->garment_type;
        $values = $this->learning->values($type);
        $target = $this->planner->target($order);
        $setups = $order->lineSetups()->with(['line', 'processes.machines'])->orderBy('id')->get();
        $lines = $this->learning->lines($values, $target['quantity'], $target['days'], $target['hours']);

        return response()->json(['data' => [
            'garment_type' => $type,
            'lines' => $lines === null ? null : [...$lines, 'chosen' => $setups->count()],
            'setups' => $setups->map(function (OrderLineSetup $s) use ($values, $target): array {
                $per = $s->target_override ?? $target['rounded'];
                $rate = $values['rate'];

                return [
                    'id' => $s->id,
                    'line_code' => $s->line->code,
                    'target_per_hour' => $per,
                    'rate' => $rate === null ? null : ['value' => round($rate['value'], 2), 'orders' => $rate['orders'], 'difference' => $per === null ? null : round($rate['value'] - $per, 2)],
                    ...$this->learning->processes($values, $s, $per),
                    'cumulative' => $this->learning->cumulative($values, $s, $target['hours']),
                ];
            })->values(),
        ]]);
    }

    /** Suggestions for a quotation: the normal rate and the lines needed at it */
    public function quotation(Quotation $quotation): JsonResponse
    {
        Gate::authorize('view', $quotation);

        $values = $this->learning->values((string) $quotation->load('style')->style->garment_type);
        $lines = $this->learning->lines($values, $quotation->order_quantity, $quotation->production_days, (int) Settings::get('production_hours_per_day'));

        return response()->json(['data' => $lines === null ? null : [
            ...$lines,
            'chosen_rate' => $quotation->normal_rate,
            'chosen_lines' => $quotation->lines_required,
        ]]);
    }

    /** What is learned and typed for a garment type */
    public function values(Request $request): JsonResponse
    {
        Gate::authorize('line_plans.view');
        $type = $request->validate(['garment_type' => ['required', $this->garmentTypes()]])['garment_type'];

        return $this->listed($type);
    }

    /** Type a value over the learned one, or remove the typed value */
    public function save(Request $request): JsonResponse
    {
        Gate::authorize('line_plans.update');
        $data = $request->validate([
            'garment_type' => ['required', $this->garmentTypes()],
            'kind' => ['required', Rule::in(array_keys(config('learning.kinds')))],
            'subject' => ['exclude_if:kind,rate', 'required', 'string', 'max:40', $request->input('kind') === 'ramp' ? 'regex:/^[1-9][0-9]{0,2}$/' : 'regex:/^[a-z0-9_]+$/'],
            'value' => ['present', 'nullable', 'numeric', 'gt:0', 'lt:100000', 'decimal:0,4'],
        ]);
        $key = ['garment_type' => $data['garment_type'], 'kind' => $data['kind'], 'subject' => (string) ($data['subject'] ?? '')];

        if ($data['value'] === null) {
            PlannerValue::query()->where($key)->get()->each->delete();
        } else {
            PlannerValue::query()->updateOrCreate($key, ['value' => (string) $data['value']]);
        }

        return $this->listed($data['garment_type']);
    }

    private function listed(string $type): JsonResponse
    {
        $values = $this->learning->values($type);
        $rows = fn (array $all) => collect($all)->map(fn (array $v, string|int $key) => ['subject' => (string) $key, ...$this->rounded($v)])->values();

        return response()->json(['data' => [
            'processes' => collect($this->planner->processes($type))->map(fn (array $p) => ['process_key' => $p['process_key'], 'name' => $p['name']]),
            'rate' => $values['rate'] === null ? null : $this->rounded($values['rate']),
            'mmp' => $rows($values['mmp']),
            'smv' => $rows($values['smv']),
            'ramp' => $rows($values['ramp']),
        ]]);
    }

    /**
     * @param  array{value: float, learned: float|null, typed: float|null, orders: int}  $v
     * @return array{value: float, learned: float|null, typed: float|null, orders: int}
     */
    private function rounded(array $v): array
    {
        return ['value' => round($v['value'], 2), 'learned' => $v['learned'] === null ? null : round($v['learned'], 2), 'typed' => $v['typed'], 'orders' => $v['orders']];
    }

    private function garmentTypes(): mixed
    {
        return Rule::in(array_keys(config('process_templates.defaults')));
    }
}
