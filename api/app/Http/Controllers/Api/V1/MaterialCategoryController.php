<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMaterialCategoryRequest;
use App\Http\Requests\Api\V1\UpdateMaterialCategoryRequest;
use App\Http\Resources\Api\V1\MaterialCategoryResource;
use App\Models\MaterialCategory;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class MaterialCategoryController extends Controller
{
    /**
     * List material category records
     *
     * `search`, `sort` (prefix `-` to reverse), filters `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', MaterialCategory::class);

        return MaterialCategoryResource::collection(ListQuery::get(
            MaterialCategory::query(),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name'],
            filters: ['is_active' => 'boolean'],
            default: 'name',
        ));
    }

    /** Show a material category */
    public function show(MaterialCategory $materialCategory): MaterialCategoryResource
    {
        Gate::authorize('view', $materialCategory);

        return new MaterialCategoryResource($materialCategory);
    }

    /** Create a material category */
    public function store(StoreMaterialCategoryRequest $request): MaterialCategoryResource
    {
        return new MaterialCategoryResource(MaterialCategory::query()->create($request->validated()));
    }

    /** Update a material category */
    public function update(UpdateMaterialCategoryRequest $request, MaterialCategory $materialCategory): MaterialCategoryResource
    {
        $materialCategory->update($request->validated());

        return new MaterialCategoryResource($materialCategory);
    }

    /** Delete a material category */
    public function destroy(MaterialCategory $materialCategory): Response
    {
        Gate::authorize('delete', $materialCategory);

        if ($materialCategory->materials()->exists()) {
            throw ValidationException::withMessages(['materialCategory' => 'Cannot delete: materials use this category. Set it inactive instead.']);
        }

        $materialCategory->delete();

        return response()->noContent();
    }
}
