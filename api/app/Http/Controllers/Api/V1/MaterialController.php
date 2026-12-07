<?php

namespace App\Http\Controllers\Api\V1;

use App\Csv\CsvSheet;
use App\Csv\MaterialCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMaterialRequest;
use App\Http\Requests\Api\V1\UpdateMaterialRequest;
use App\Http\Resources\Api\V1\MaterialResource;
use App\Models\Material;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class MaterialController extends Controller
{
    use HandlesCsv;

    /**
     * List material records
     *
     * `search`, `sort` (prefix `-` to reverse), filters `material_category_id`, `unit_id`, `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Material::class);

        return MaterialResource::collection(ListQuery::get(
            Material::query()->with(['category', 'unit']),
            $request,
            search: ['code', 'name', 'composition', 'specification'],
            sortable: ['code', 'name', 'wastage_percent'],
            filters: ['material_category_id' => 'integer', 'unit_id' => 'integer', 'is_active' => 'boolean'],
            default: 'code',
        ));
    }

    /** Show a material */
    public function show(Material $material): MaterialResource
    {
        Gate::authorize('view', $material);

        return new MaterialResource($material->load(['category', 'unit']));
    }

    /** Create a material */
    public function store(StoreMaterialRequest $request): MaterialResource
    {
        return new MaterialResource(Material::query()->create($request->validated())->load(['category', 'unit']));
    }

    /** Update a material */
    public function update(UpdateMaterialRequest $request, Material $material): MaterialResource
    {
        $material->update($request->validated());

        return new MaterialResource($material->load(['category', 'unit']));
    }

    /** Delete a material */
    public function destroy(Material $material): Response
    {
        Gate::authorize('delete', $material);

        if (DB::table('style_bom_lines')->where('material_id', $material->id)->exists()
            || DB::table('order_bom_lines')->where('material_id', $material->id)->exists()
            || DB::table('material_readiness')->where('material_id', $material->id)->exists()) {
            throw ValidationException::withMessages(['material' => 'Cannot delete: it is used by styles or orders. Set it inactive instead.']);
        }

        $material->delete();

        return response()->noContent();
    }

    protected function sheet(): CsvSheet
    {
        return new MaterialCsv;
    }
}
