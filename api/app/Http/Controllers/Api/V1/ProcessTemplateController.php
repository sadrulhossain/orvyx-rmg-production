<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveProcessTemplateRequest;
use App\Models\ProcessTemplate;
use App\Services\ProcessTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ProcessTemplateController extends Controller
{
    public function __construct(private readonly ProcessTemplates $templates) {}

    /** List the process template of every garment type */
    public function index(): JsonResponse
    {
        Gate::authorize('process_templates.view');

        return response()->json([
            'data' => array_map($this->present(...), array_keys(config('process_templates.defaults'))),
            'stage_types' => config('process_templates.stage_types'),
        ]);
    }

    /**
     * Save the factory's own version of a template
     *
     * Orders already planned keep the copy they took.
     */
    public function update(SaveProcessTemplateRequest $request, string $garmentType): JsonResponse
    {
        $template = ProcessTemplate::query()->firstOrNew(['garment_type' => $garmentType]);
        $template->fill(['stages' => $request->validated('stages')])->save();

        return response()->json(['data' => $this->present($garmentType)]);
    }

    /** Go back to the standard template */
    public function destroy(string $garmentType): JsonResponse
    {
        Gate::authorize('process_templates.update');
        abort_unless(config()->has("process_templates.defaults.{$garmentType}"), 404);

        ProcessTemplate::query()->where('garment_type', $garmentType)->first()?->delete();

        return response()->json(['data' => $this->present($garmentType)]);
    }

    /** @return array<string, mixed> */
    private function present(string $garmentType): array
    {
        return [
            'garment_type' => $garmentType,
            'label' => config("process_templates.defaults.{$garmentType}.label"),
            'changed' => ProcessTemplate::query()->where('garment_type', $garmentType)->exists(),
            'stages' => $this->templates->stages($garmentType),
        ];
    }
}
