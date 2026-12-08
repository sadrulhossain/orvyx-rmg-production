<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\OutsourcedJob;
use App\Services\OutsourcedWork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OutsourcedJobController extends Controller
{
    public function __construct(private readonly OutsourcedWork $work) {}

    /** The latest outsourced jobs, unfinished ones first */
    public function index(): JsonResponse
    {
        Gate::authorize('outsourced_jobs.view');

        $jobs = OutsourcedJob::query()->with('order')->orderByRaw("status = 'received'")->orderByDesc('id')->limit(200)->get();
        $labels = OrderStage::query()->whereIn('order_id', $jobs->pluck('order_id'))->get()
            ->mapWithKeys(fn (OrderStage $s) => ["{$s->order_id}:{$s->key}" => $s->label]);

        return response()->json(['data' => $jobs->map(fn (OutsourcedJob $j) => [
            'id' => $j->id,
            'order_number' => $j->order->number,
            'stage' => $labels["{$j->order_id}:{$j->stage_key}"] ?? $j->stage_key,
            'vendor' => $j->vendor,
            'quantity' => $j->quantity,
            'received' => $j->received,
            'rejected' => $j->rejected,
            'status' => $j->status,
            'status_label' => config("statuses.outsourced_job.states.{$j->status}.label"),
            'sent_date' => $j->sent_date?->format('Y-m-d'),
            'due_date' => $j->due_date?->format('Y-m-d'),
            'notes' => $j->notes,
        ])]);
    }

    /** Add a job for a stage that is done outside */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('outsourced_jobs.create');

        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'stage_key' => ['required', 'string', 'max:40'],
            'vendor' => ['required', 'string', 'max:150'],
            'quantity' => ['required', 'integer', 'between:1,1000000'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $order = Order::query()->findOrFail($data['order_id']);

        if (! in_array($order->status, ['planned', 'in_production'], true)) {
            throw ValidationException::withMessages(['order_id' => 'Choose a planned order or one in production.']);
        }

        $this->work->requireOutside($order, $data['stage_key']);

        return response()->json(['data' => ['id' => OutsourcedJob::query()->create($data)->id]], 201);
    }

    /** Send the pieces out */
    public function send(Request $request, OutsourcedJob $job): JsonResponse
    {
        Gate::authorize('outsourced_jobs.update');
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow']]);

        $this->work->send($job, $data['date'], $request->user()->id);

        return response()->json(['data' => ['id' => $job->id]]);
    }

    /** Receive pieces back, good and rejected */
    public function receive(Request $request, OutsourcedJob $job): JsonResponse
    {
        Gate::authorize('outsourced_jobs.update');
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'received' => ['required', 'integer', 'between:0,1000000'],
            'rejected' => ['nullable', 'integer', 'between:0,1000000'],
        ]);

        $this->work->receive($job, (int) $data['received'], (int) ($data['rejected'] ?? 0), $data['date'], $request->user()->id);

        return response()->json(['data' => ['id' => $job->id]]);
    }

    /** Delete a job entered by mistake, with what was counted from it */
    public function destroy(OutsourcedJob $job): Response
    {
        Gate::authorize('outsourced_jobs.delete');
        $this->work->remove($job);

        return response()->noContent();
    }
}
