<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DefectCode;
use App\Models\DefectEntry;
use App\Models\OrderStage;
use App\Models\ReworkJob;
use App\Services\QualityControl;
use App\Support\LineScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class QualityController extends Controller
{
    public function __construct(private readonly QualityControl $quality) {}

    /** A day's defect entries and all open rework, on the user's lines */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('quality.view');

        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $ids = LineScope::ids($request->user());

        $entries = DefectEntry::query()->with(['order', 'line', 'bundle'])->where('work_date', $data['date'])
            ->when($ids !== null, fn ($q) => $q->whereIn('line_id', $ids))->orderByDesc('id')->limit(200)->get();
        $jobs = ReworkJob::query()->with(['order', 'line', 'entry'])->where('status', 'open')
            ->when($ids !== null, fn ($q) => $q->whereIn('line_id', $ids))->orderBy('id')->limit(200)->get();

        $labels = OrderStage::query()->whereIn('order_id', $entries->pluck('order_id')->merge($jobs->pluck('order_id')))->get()
            ->mapWithKeys(fn (OrderStage $s) => ["{$s->order_id}:{$s->key}" => $s->label]);
        $names = DefectCode::query()->pluck('name', 'code');

        return response()->json(['data' => [
            'entries' => $entries->map(fn (DefectEntry $e) => [
                'id' => $e->id,
                'hour' => $e->hour,
                'order_number' => $e->order->number,
                'stage' => $labels["{$e->order_id}:{$e->stage_key}"] ?? $e->stage_key,
                'line_code' => $e->line->code,
                'bundle' => $e->bundle?->number,
                'defect' => $names[$e->getAttribute('defect_code')] ?? $e->getAttribute('defect_code'),
                'severity' => config('defect_codes.severities.'.$e->getAttribute('severity')),
                'operator_ref' => $e->getAttribute('operator_ref'),
                'quantity' => $e->quantity,
                'action' => config('production.defect_actions.'.$e->getAttribute('action')),
                'reject_grade' => $e->getAttribute('reject_grade'),
            ]),
            'rework' => $jobs->map(fn (ReworkJob $j) => [
                'id' => $j->id,
                'order_number' => $j->order->number,
                'line_code' => $j->line->code,
                'found_at' => $labels["{$j->order_id}:{$j->getAttribute('from_stage')}"] ?? $j->getAttribute('from_stage'),
                'send_to' => $labels["{$j->order_id}:{$j->getAttribute('to_stage')}"] ?? $j->getAttribute('to_stage'),
                'defect' => $names[$j->entry->getAttribute('defect_code')] ?? $j->entry->getAttribute('defect_code'),
                'operator_ref' => $j->entry->getAttribute('operator_ref'),
                'quantity' => $j->quantity,
            ]),
        ]]);
    }

    /** Record a defect and what happens to the pieces */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('quality.create');

        $data = $request->validate([
            'line_id' => ['required', 'integer', 'exists:lines,id'],
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'stage_key' => ['required', 'string', 'max:40'],
            'work_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'hour' => ['required', 'integer', 'between:0,23'],
            'bundle_code' => ['nullable', 'string', 'max:80'],
            'defect_code' => ['required', 'string', Rule::exists('defect_codes', 'code')->where('is_active', true)],
            'operation_id' => ['nullable', 'integer', 'exists:operations,id'],
            'operator_ref' => ['nullable', 'string', 'max:40'],
            'quantity' => ['required', 'integer', 'between:1,100000'],
            'piece_numbers' => ['nullable', 'array', 'max:10000'],
            'piece_numbers.*' => ['integer', 'min:1'],
            'action' => ['required', Rule::in(array_keys(config('production.defect_actions')))],
            'reject_grade' => ['nullable', 'required_if:action,rejected', Rule::in(array_keys(config('defect_codes.reject_grades')))],
        ]);

        LineScope::require($request->user(), (int) $data['line_id']);

        return response()->json(['data' => ['id' => $this->quality->record($data, $request->user()->id)->id]], 201);
    }

    /** Remove a wrong defect entry with its rework and counts */
    public function destroy(Request $request, DefectEntry $entry): Response
    {
        Gate::authorize('quality.delete');
        LineScope::require($request->user(), $entry->line_id);
        $this->quality->remove($entry);

        return response()->noContent();
    }

    /**
     * Record how rework came back
     *
     * `parts` lists any parts replaced to save the garments.
     */
    public function result(Request $request, ReworkJob $job): JsonResponse
    {
        Gate::authorize('quality.create');
        LineScope::require($request->user(), $job->line_id);

        $data = $request->validate([
            'passed' => ['required', 'integer', 'between:0,100000'],
            'rejected' => ['required', 'integer', 'between:0,100000'],
            'reject_grade' => ['nullable', Rule::requiredIf($request->integer('rejected') > 0), Rule::in(array_keys(config('defect_codes.reject_grades')))],
            'work_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'hour' => ['required', 'integer', 'between:0,23'],
            'parts' => ['sometimes', 'array', 'max:20'],
            'parts.*.part' => ['required', 'string', 'max:100'],
            'parts.*.quantity' => ['required', 'integer', 'between:1,100000'],
        ]);

        $this->quality->finish($job, $data, $request->user()->id);

        return response()->json(['data' => ['id' => $job->id]]);
    }
}
