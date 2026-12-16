<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DefectCode;
use App\Models\Line;
use App\Models\LineAllocation;
use App\Models\LineHourOutput;
use App\Models\Operation;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\StageCount;
use App\Services\FloorTracking;
use App\Services\Stations;
use App\Support\LineScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class FloorController extends Controller
{
    public function __construct(private readonly FloorTracking $floor, private readonly Stations $stations) {}

    /** What the floor screens choose from: the user's lines, open orders with their stages, and defect lists */
    public function options(Request $request): JsonResponse
    {
        abort_unless(Gate::allows('floor_tracking.view') || Gate::allows('quality.view'), 403);

        $ids = LineScope::ids($request->user());

        return response()->json(['data' => [
            'lines' => Line::query()->with('section')->where('is_active', true)
                ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('code')->get()
                ->map(fn (Line $l) => ['id' => $l->id, 'code' => $l->code, 'name' => $l->name, 'stage_type' => $l->section->stage_type]),
            'orders' => Order::query()->with(['style', 'stages' => fn ($q) => $q->where('enabled', true)->orderBy('sort')])
                ->whereIn('status', ['planned', 'in_production'])->orderBy('number')->get()
                ->map(fn (Order $o) => [
                    'id' => $o->id,
                    'number' => $o->number,
                    'style_code' => $o->style->code,
                    'stages' => $o->stages->map(fn (OrderStage $s) => $s->only(['key', 'label', 'type', 'outsourced']))->values(),
                ]),
            'defect_codes' => DefectCode::query()->where('is_active', true)->orderBy('name')->get(['code', 'name', 'severity']),
            'operations' => Operation::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'actions' => self::choices(config('production.defect_actions')),
            'reject_grades' => self::choices(config('defect_codes.reject_grades')),
        ]]);
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    private static function choices(array $labels): array
    {
        return array_map(fn (string $value) => ['value' => $value, 'label' => $labels[$value]], array_keys($labels));
    }

    /** A line's day: targets, output hour by hour and the entries behind it */
    public function hours(Request $request): JsonResponse
    {
        Gate::authorize('floor_tracking.view');

        $data = $request->validate(['line_id' => ['required', 'integer'], 'date' => ['required', 'date_format:Y-m-d']]);
        $line = (int) $data['line_id'];
        LineScope::require($request->user(), $line);

        $labels = [];
        $label = function (int $orderId, string $key) use (&$labels): string {
            $labels[$orderId] ??= OrderStage::query()->where('order_id', $orderId)->pluck('label', 'key')->all();

            return $labels[$orderId][$key] ?? $key;
        };

        return response()->json(['data' => [
            'targets' => LineAllocation::query()->with('order')->where('line_id', $line)
                ->where('start_date', '<=', $data['date'])->where('end_date', '>=', $data['date'])->get()
                ->map(fn (LineAllocation $a) => [
                    'order_number' => $a->order->number,
                    'stage' => $label($a->order_id, $a->stage_key),
                    'hourly_target' => $a->hourly_target,
                ]),
            'hours' => LineHourOutput::query()->with('order')->where('line_id', $line)->where('work_date', $data['date'])
                ->orderBy('hour')->orderBy('order_id')->get()
                ->filter(fn (LineHourOutput $h) => $h->quantity_in + $h->quantity_out + $h->quantity_rejected + $h->quantity_reworked > 0)
                ->values()
                ->map(fn (LineHourOutput $h) => [
                    'hour' => $h->hour,
                    'order_number' => $h->order->number,
                    'stage' => $label($h->order_id, $h->stage_key),
                    'in' => $h->quantity_in,
                    'out' => $h->quantity_out,
                    'rejected' => $h->quantity_rejected,
                    'reworked' => $h->quantity_reworked,
                ]),
            // Counts made by quality are removed from the quality screen.
            'entries' => StageCount::query()->with(['order', 'bundle', 'operator'])->where('line_id', $line)->where('work_date', $data['date'])
                ->whereNull('defect_entry_id')->whereNull('carton_id')->whereNull('qc_check_id')->orderByDesc('id')->limit(200)->get()
                ->map(fn (StageCount $c) => [
                    'id' => $c->id,
                    'hour' => $c->hour,
                    'order_number' => $c->order->number,
                    'stage' => $label($c->order_id, $c->stage_key),
                    'bundle' => $c->bundle?->number,
                    'operator' => $c->operator?->name,
                    'in' => $c->quantity_in,
                    'out' => $c->quantity_out,
                ]),
        ]]);
    }

    /** Orders in production, the earliest delivery first */
    public function orders(): JsonResponse
    {
        Gate::authorize('floor_tracking.view');

        return response()->json(['data' => DB::select(<<<'SQL'
            select o.id, o.number, s.code as style_code, o.delivery_date,
                   coalesce((select sum(quantity) from order_lines where order_id = o.id), 0)::int as ordered
            from orders o
            join styles s on s.id = o.style_id
            where o.status = 'in_production'
            order by o.delivery_date, o.number
            SQL)]);
    }

    /** An order's counts, work in progress and waiting pieces, stage by stage */
    public function progress(Order $order): JsonResponse
    {
        Gate::authorize('floor_tracking.view');

        return response()->json(['data' => $this->floor->progress($order)]);
    }

    /**
     * Record pieces received and passed by a stage on a line
     *
     * `bundle_code` (as on the ticket) ties the count to a bundle.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('floor_tracking.create');

        $data = $request->validate([
            'line_id' => ['required', 'integer', 'exists:lines,id'],
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'stage_key' => ['required', 'string', 'max:40'],
            // The server keeps UTC, so a factory ahead of it may already be on the next day.
            'work_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'hour' => ['required', 'integer', 'between:0,23'],
            'bundle_code' => ['nullable', 'string', 'max:80'],
            'quantity_in' => ['nullable', 'integer', 'between:0,1000000'],
            'quantity_out' => ['nullable', 'integer', 'between:0,1000000'],
        ]);

        LineScope::require($request->user(), (int) $data['line_id']);
        $this->stations->requireOwner($request->user(), $data['stage_key']);

        $in = (int) ($data['quantity_in'] ?? 0);
        $out = (int) ($data['quantity_out'] ?? 0);

        if ($in + $out === 0) {
            throw ValidationException::withMessages(['quantity_out' => 'Enter the pieces received or passed.']);
        }

        $count = $this->floor->onOrder((int) $data['order_id'], function (Order $order) use ($request, $data, $in, $out): StageCount {
            $stage = $this->floor->stage($order, $data['stage_key']);

            if ($stage->type === 'cutting') {
                throw ValidationException::withMessages(['stage_key' => 'Cutting is counted from the lays that are cut.']);
            }

            if ($stage->type === 'packing') {
                throw ValidationException::withMessages(['stage_key' => 'Packing is counted from the cartons.']);
            }

            if ($stage->outsourced) {
                throw ValidationException::withMessages(['stage_key' => 'This stage is done outside; use outsourced work.']);
            }

            $line = Line::query()->with('section')->findOrFail($data['line_id']);

            // A quality check happens wherever the garments are.
            if (! $line->is_active || ($stage->type !== 'quality' && $line->section->stage_type !== $stage->type)) {
                throw ValidationException::withMessages(['line_id' => 'Choose an active line of a section that does this kind of work.']);
            }

            $bundle = $this->floor->bundle($order, $data['bundle_code'] ?? null);

            $count = $this->floor->add([
                'order_id' => $order->id, 'stage_key' => $stage->key, 'line_id' => $line->id, 'bundle_id' => $bundle?->id,
                'work_date' => $data['work_date'], 'hour' => $data['hour'],
                'quantity_in' => $in, 'quantity_out' => $out, 'user_id' => $request->user()->id,
            ]);

            if ($bundle !== null) {
                $this->floor->checkBundle($bundle, $stage->key);
            }

            return $count;
        });

        return response()->json(['data' => ['id' => $count->id]], 201);
    }

    /** Remove a wrong count */
    public function destroy(Request $request, StageCount $count): Response
    {
        Gate::authorize('floor_tracking.delete');
        LineScope::require($request->user(), $count->line_id);

        if ($count->getAttribute('defect_entry_id') !== null || $count->getAttribute('outsourced_job_id') !== null || $count->getAttribute('carton_id') !== null || $count->getAttribute('qc_check_id') !== null) {
            throw ValidationException::withMessages(['count' => 'Remove the defect entry, outsourced job or carton that made this count.']);
        }

        $this->floor->onOrder($count->order_id, fn () => $this->floor->remove($count));

        return response()->noContent();
    }
}
