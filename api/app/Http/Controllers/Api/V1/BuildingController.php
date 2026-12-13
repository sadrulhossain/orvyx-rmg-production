<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreBuildingRequest;
use App\Http\Requests\Api\V1\UpdateBuildingRequest;
use App\Http\Resources\Api\V1\BuildingResource;
use App\Models\Building;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BuildingController extends Controller
{
    /**
     * List buildings
     *
     * `search`, `sort` (prefix `-` to reverse), filters `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Building::class);

        return BuildingResource::collection(ListQuery::get(
            Building::query(),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name'],
            filters: ['is_active' => 'boolean'],
            default: 'code',
        ));
    }

    /** Show a building */
    public function show(Building $building): BuildingResource
    {
        Gate::authorize('view', $building);

        return new BuildingResource($building);
    }

    /** Create a building */
    public function store(StoreBuildingRequest $request): BuildingResource
    {
        return new BuildingResource(Building::query()->create($request->validated()));
    }

    /** Update a building */
    public function update(UpdateBuildingRequest $request, Building $building): BuildingResource
    {
        $building->update($request->validated());

        return new BuildingResource($building);
    }

    /** Delete a building */
    public function destroy(Building $building): Response
    {
        Gate::authorize('delete', $building);

        if ($building->floors()->exists()) {
            throw ValidationException::withMessages(['building' => 'Cannot delete: floors belong to this building. Set it inactive instead.']);
        }

        $building->delete();

        return response()->noContent();
    }
}
