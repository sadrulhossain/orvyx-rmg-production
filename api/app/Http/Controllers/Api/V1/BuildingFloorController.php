<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreBuildingFloorRequest;
use App\Http\Requests\Api\V1\UpdateBuildingFloorRequest;
use App\Http\Resources\Api\V1\BuildingFloorResource;
use App\Models\BuildingFloor;
use App\Models\Machine;
use App\Models\Section;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BuildingFloorController extends Controller
{
    /**
     * List building floors
     *
     * `search`, `sort` (prefix `-` to reverse), filters `building_id`, `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', BuildingFloor::class);

        return BuildingFloorResource::collection(ListQuery::get(
            BuildingFloor::query()->with('building'),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name'],
            filters: ['building_id' => 'integer', 'is_active' => 'boolean'],
            default: 'code',
        ));
    }

    /** Show a building floor */
    public function show(BuildingFloor $buildingFloor): BuildingFloorResource
    {
        Gate::authorize('view', $buildingFloor);

        return new BuildingFloorResource($buildingFloor->load('building'));
    }

    /** Create a building floor */
    public function store(StoreBuildingFloorRequest $request): BuildingFloorResource
    {
        return new BuildingFloorResource(BuildingFloor::query()->create($request->validated())->load('building'));
    }

    /** Update a building floor */
    public function update(UpdateBuildingFloorRequest $request, BuildingFloor $buildingFloor): BuildingFloorResource
    {
        $buildingFloor->update($request->validated());

        return new BuildingFloorResource($buildingFloor->load('building'));
    }

    /** Delete a building floor */
    public function destroy(BuildingFloor $buildingFloor): Response
    {
        Gate::authorize('delete', $buildingFloor);

        if (Section::query()->where('building_floor_id', $buildingFloor->id)->exists() || Machine::query()->where('building_floor_id', $buildingFloor->id)->exists()) {
            throw ValidationException::withMessages(['building_floor' => 'Cannot delete: sections or machines are on this floor. Set it inactive instead.']);
        }

        $buildingFloor->delete();

        return response()->noContent();
    }
}
