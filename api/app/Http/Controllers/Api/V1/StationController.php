<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FaultyPart;
use App\Models\Line;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\QcCheck;
use App\Models\QcDefect;
use App\Models\StageCount;
use App\Models\StationUser;
use App\Models\User;
use App\Services\Stations;
use App\Support\LineScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class StationController extends Controller
{
    public function __construct(private readonly Stations $stations) {}

    /** The stations and check points, who records each, and the orders to record */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('stations.view');

        $owners = StationUser::query()->pluck('user_id', 'station_key');
        $names = User::query()->whereIn('id', $owners)->pluck('name', 'id');
        $ids = LineScope::ids($request->user());
        $all = [...config('stations.stations'), ...config('stations.qc_points')];

        return response()->json(['data' => [
            'stations' => collect($all)->map(fn (string $label, string $key) => [
                'key' => $key,
                'label' => $label,
                'check' => array_key_exists($key, config('stations.qc_points')),
                'on_line' => $key === config('stations.line_qc'),
                'user_id' => $owners[$key] ?? null,
                'user_name' => isset($owners[$key]) ? $names[$owners[$key]] ?? null : null,
            ])->values(),
            'orders' => Order::query()->with(['stages' => fn ($q) => $q->where('enabled', true)->orderBy('sort')])
                ->whereIn('status', ['planned', 'in_production'])->orderBy('number')->get()
                ->map(fn (Order $o) => [
                    'id' => $o->id,
                    'number' => $o->number,
                    'stations' => $o->stages->map(fn (OrderStage $s) => $s->key)->filter(fn (string $k) => isset($all[$k]))->values(),
                ]),
            'lines' => Line::query()->where('is_active', true)->whereRelation('section', 'stage_type', 'sewing')
                ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('code')->get(['id', 'code', 'name']),
            'users' => $request->user()->can('stations.assign') ? User::query()->whereNull('suspended_at')->orderBy('name')->get(['id', 'name']) : [],
        ]]);
    }

    /** Set the one user who records a station, or none */
    public function assign(Request $request, string $station): Response
    {
        Gate::authorize('stations.assign');
        $this->known($station);
        $data = $request->validate(['user_id' => ['present', 'nullable', 'integer', 'exists:users,id']]);

        if ($data['user_id'] === null) {
            StationUser::query()->where('station_key', $station)->get()->each->delete();
        } else {
            StationUser::query()->updateOrCreate(['station_key' => $station], ['user_id' => $data['user_id']]);
        }

        return response()->noContent();
    }

    /** What a station or check point recorded for an order */
    public function show(Request $request, string $station, Order $order): JsonResponse
    {
        Gate::authorize('stations.view');
        $this->known($station);

        $processes = $this->stations->processes($order, $station);
        $ids = LineScope::ids($request->user());

        return response()->json(['data' => [
            'processes' => collect($processes)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values(),
            'days' => $this->stations->entries($order->id, $station)->orderByDesc('work_date')->get()
                ->map(fn (StageCount $c) => ['work_date' => $c->work_date->format('Y-m-d'), 'in' => $c->quantity_in, 'out' => $c->quantity_out]),
            'checks' => QcCheck::query()->with(['defects.parts', 'line'])->where('order_id', $order->id)->where('stage_key', $station)
                ->when($ids !== null && $station === config('stations.line_qc'), fn ($q) => $q->whereIn('line_id', $ids))
                ->orderByDesc('work_date')->orderByDesc('id')->limit(200)->get()
                ->map(fn (QcCheck $c) => [
                    'id' => $c->id,
                    'work_date' => $c->work_date->format('Y-m-d'),
                    'line_code' => $c->line?->code,
                    'checked' => $c->checked,
                    'good' => $c->checked - $c->defective,
                    'defective' => $c->defective,
                    'defects' => $c->defects->map(fn (QcDefect $d) => [
                        'id' => $d->id,
                        'process' => $processes[$d->process_key] ?? $d->process_key,
                        'quantity' => $d->quantity,
                        'reworked' => $d->reworked,
                        'recovered' => $d->recovered,
                        'scrapped' => $d->scrapped,
                        'open' => $d->open(),
                        'parts' => $d->parts->map(fn (FaultyPart $p) => "{$p->quantity} x {$p->getAttribute('part')} (".($processes[$p->getAttribute('process_key')] ?? $p->getAttribute('process_key')).')')->values(),
                    ]),
                ]),
        ]]);
    }

    /** Record the pieces a station received and passed on a day; replaces that day's figures */
    public function count(Request $request, string $station): Response
    {
        Gate::authorize('stations.record');
        abort_unless(array_key_exists($station, config('stations.stations')), 404);
        $this->stations->requireOwner($request->user(), $station);

        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'work_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'in' => ['required', 'integer', 'between:0,1000000'],
            'out' => ['required', 'integer', 'between:0,1000000'],
        ]);

        $this->stations->count((int) $data['order_id'], $station, $data['work_date'], (int) $data['in'], (int) $data['out'], $request->user()->id);

        return response()->noContent();
    }

    /** Record the pieces checked and the defective ones by the process at fault */
    public function check(Request $request, string $station): JsonResponse
    {
        Gate::authorize('stations.record');
        abort_unless(array_key_exists($station, config('stations.qc_points')), 404);
        $this->stations->requireOwner($request->user(), $station);

        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'line_id' => ['nullable', 'integer'],
            'work_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'checked' => ['required', 'integer', 'between:1,1000000'],
            'defects' => ['array', 'max:40'],
            'defects.*.process' => ['required', 'string', 'max:40', 'distinct'],
            'defects.*.quantity' => ['required', 'integer', 'between:1,1000000'],
        ]);

        if ($station === config('stations.line_qc')) {
            LineScope::require($request->user(), isset($data['line_id']) ? (int) $data['line_id'] : null);
        }

        return response()->json(['data' => ['id' => $this->stations->check($station, $data, $request->user()->id)->id]], 201);
    }

    /** Record how defective pieces ended: reworked, recovered or scrapped, with the faulty parts left */
    public function resolve(Request $request, QcDefect $defect): Response
    {
        Gate::authorize('stations.record');
        $this->guard($request, $defect->check);

        $data = $request->validate([
            'work_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'reworked' => ['nullable', 'integer', 'between:0,1000000'],
            'recovered' => ['nullable', 'integer', 'between:0,1000000'],
            'scrapped' => ['nullable', 'integer', 'between:0,1000000'],
            'parts' => ['array', 'max:40'],
            'parts.*.part' => ['required', 'string', 'max:100'],
            'parts.*.process' => ['required', 'string', 'max:40'],
            'parts.*.quantity' => ['required', 'integer', 'between:1,1000000'],
        ]);

        $this->stations->resolve($defect, $data, $request->user()->id);

        return response()->noContent();
    }

    /** Remove a wrong check */
    public function destroy(Request $request, QcCheck $check): Response
    {
        Gate::authorize('stations.record');
        $this->guard($request, $check);
        $this->stations->remove($check);

        return response()->noContent();
    }

    private function guard(Request $request, QcCheck $check): void
    {
        $this->stations->requireOwner($request->user(), $check->stage_key);

        if ($check->line_id !== null) {
            LineScope::require($request->user(), $check->line_id);
        }
    }

    private function known(string $station): void
    {
        abort_unless(array_key_exists($station, [...config('stations.stations'), ...config('stations.qc_points')]), 404);
    }
}
