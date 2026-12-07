<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveBreakdownRequest;
use App\Models\Operation;
use App\Models\OperationBreakdown;
use App\Models\Style;
use App\Services\ProcessTemplates;
use App\Support\SyncLines;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class OperationBreakdownController extends Controller
{
    public function __construct(private readonly ProcessTemplates $templates) {}

    /** A style's operations with standard times, and the stages they can belong to */
    public function index(Style $style): JsonResponse
    {
        Gate::authorize('view', $style);

        return $this->answer($style);
    }

    /** Replace the operation breakdown */
    public function save(SaveBreakdownRequest $request, Style $style): JsonResponse
    {
        $lines = $request->validated('lines');
        $standard = Operation::query()->whereIn('id', array_column($lines, 'operation_id'))->pluck('smv', 'id');

        SyncLines::sync($style->operations(), array_map(fn (array $line, int $i) => [
            'operation_id' => (int) $line['operation_id'],
            'stage_key' => $line['stage_key'],
            'sequence' => $i + 1,
            // Left out: the operation's own standard time.
            'smv' => $line['smv'] ?? $standard[$line['operation_id']],
        ], $lines, array_keys($lines)), ['stage_key', 'operation_id']);

        return $this->answer($style);
    }

    private function answer(Style $style): JsonResponse
    {
        return response()->json(['data' => [
            'stages' => $this->templates->stages($style->garment_type),
            'lines' => $style->operations()->with('operation')->orderBy('sequence')->get()->map(fn (OperationBreakdown $b) => [
                'operation_id' => $b->operation_id,
                'operation_code' => $b->operation->code,
                'operation_name' => $b->operation->name,
                'stage_key' => $b->stage_key,
                'smv' => $b->smv,
            ]),
            'total_smv' => number_format((float) $style->operations()->sum('smv'), 3, '.', ''),
        ]]);
    }
}
