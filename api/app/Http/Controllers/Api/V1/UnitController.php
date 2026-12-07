<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUnitRequest;
use App\Http\Requests\Api\V1\UpdateUnitRequest;
use App\Http\Resources\Api\V1\UnitResource;
use App\Models\Unit;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UnitController extends Controller
{
    /**
     * List unit records
     *
     * `search`, `sort` (prefix `-` to reverse), filters `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Unit::class);

        return UnitResource::collection(ListQuery::get(
            Unit::query(),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name'],
            filters: ['is_active' => 'boolean'],
            default: 'name',
        ));
    }

    /** Show a unit */
    public function show(Unit $unit): UnitResource
    {
        Gate::authorize('view', $unit);

        return new UnitResource($unit);
    }

    /** Create a unit */
    public function store(StoreUnitRequest $request): UnitResource
    {
        return new UnitResource(Unit::query()->create($request->validated()));
    }

    /** Update a unit */
    public function update(UpdateUnitRequest $request, Unit $unit): UnitResource
    {
        $unit->update($request->validated());

        return new UnitResource($unit);
    }

    /** Delete a unit */
    public function destroy(Unit $unit): Response
    {
        Gate::authorize('delete', $unit);

        if ($unit->materials()->exists()) {
            throw ValidationException::withMessages(['unit' => 'Cannot delete: materials are measured in this unit. Set it inactive instead.']);
        }

        if ($unit->conversionsFrom()->exists()) {
            throw ValidationException::withMessages(['unit' => 'Cannot delete: unit conversions use this unit. Set it inactive instead.']);
        }

        if ($unit->conversionsTo()->exists()) {
            throw ValidationException::withMessages(['unit' => 'Cannot delete: unit conversions use this unit. Set it inactive instead.']);
        }

        $unit->delete();

        return response()->noContent();
    }
}
