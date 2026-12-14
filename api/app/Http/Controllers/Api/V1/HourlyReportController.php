<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\HourlyCount;
use App\Models\Order;
use App\Models\OrderLineSetup;
use App\Services\HourlyReport;
use App\Support\LineScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** The hourly line report, entered by the line supervisor. */
class HourlyReportController extends Controller
{
    public function __construct(private readonly HourlyReport $report) {}

    /**
     * Lines with a setup, for choosing what to report on
     *
     * Only the user's own lines unless they may work on every line.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('floor_tracking.view');
        $ids = LineScope::ids($request->user());

        $setups = OrderLineSetup::query()->with(['order', 'line'])->whereHas('order', fn ($q) => $q->whereIn('status', ['confirmed', 'planned', 'in_production']))
            ->when($ids !== null, fn ($q) => $q->whereIn('line_id', $ids))->orderBy('start_date')->orderBy('id')->limit(500)->get();

        return response()->json(['data' => [
            'calendar' => $this->report->calendar(),
            'setups' => $setups->map(fn (OrderLineSetup $s) => [
                'id' => $s->id, 'order_id' => $s->order_id, 'order_number' => $s->order->number, 'line_id' => $s->line_id, 'line_code' => $s->line->code,
                'start_date' => $s->start_date->format('Y-m-d'), 'end_date' => $s->end_date->format('Y-m-d'),
            ]),
        ]]);
    }

    /**
     * One line's hourly report on an order
     *
     * A row per day, a column per hour (breaks and overtime shown), the totals, and under them the expected, current
     * and remaining output, the hours, and the target, current and required output per hour.
     */
    public function show(Request $request, OrderLineSetup $setup): JsonResponse
    {
        Gate::authorize('floor_tracking.view');
        LineScope::require($request->user(), $setup->line_id);

        return response()->json(['data' => $this->report->report($setup)]);
    }

    /** Enter the pieces a line made in one hour. Entering the hour again replaces it. */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('floor_tracking.create');
        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'line_id' => ['required', 'integer', 'exists:lines,id'],
            'work_date' => ['required', 'date_format:Y-m-d'],
            'hour' => ['required', 'integer', 'between:0,23'],
            'quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);
        LineScope::require($request->user(), $data['line_id']);

        $count = $this->report->record($data, $request->user()?->id);
        $setup = OrderLineSetup::query()->where(['order_id' => $count->order_id, 'line_id' => $count->line_id])->firstOrFail();

        return response()->json(['data' => $this->report->report($setup)], 201);
    }

    /** Remove an hour entered by mistake */
    public function destroy(Request $request, HourlyCount $count): Response
    {
        Gate::authorize('floor_tracking.delete');
        LineScope::require($request->user(), $count->line_id);
        $this->report->remove($count);

        return response()->noContent();
    }

    /** The daily line production report: all lines side by side for one day */
    public function daily(Request $request): JsonResponse
    {
        Gate::authorize('floor_tracking.view');
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->report->daily($data['date'], LineScope::ids($request->user()))]);
    }

    /** Mark a finished order as abnormal, so that learning leaves it out */
    public function abnormal(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('update', $order);
        $data = $request->validate(['is_abnormal' => ['required', 'boolean']]);

        if (! in_array($order->status, ['packed', 'delivered', 'closed'], true)) {
            throw ValidationException::withMessages(['order' => 'Only a finished order can be marked abnormal.']);
        }

        $order->is_abnormal = (bool) $data['is_abnormal'];
        $order->save();

        return response()->json(['data' => ['id' => $order->id, 'is_abnormal' => $order->is_abnormal]]);
    }
}
