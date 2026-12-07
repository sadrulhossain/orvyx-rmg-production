<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUnitConversionRequest;
use App\Http\Requests\Api\V1\UpdateUnitConversionRequest;
use App\Http\Resources\Api\V1\UnitConversionResource;
use App\Models\UnitConversion;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class UnitConversionController extends Controller
{
    /** List unit conversions */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', UnitConversion::class);

        return UnitConversionResource::collection(ListQuery::get(
            UnitConversion::query()->with(['from', 'to']),
            $request,
            filters: ['from_unit_id' => 'integer', 'to_unit_id' => 'integer'],
        ));
    }

    /** Show a unit conversion */
    public function show(UnitConversion $unitConversion): UnitConversionResource
    {
        Gate::authorize('view', $unitConversion);

        return new UnitConversionResource($unitConversion->load(['from', 'to']));
    }

    /** Create a unit conversion */
    public function store(StoreUnitConversionRequest $request): UnitConversionResource
    {
        return new UnitConversionResource(UnitConversion::query()->create($request->validated())->load(['from', 'to']));
    }

    /** Update a unit conversion */
    public function update(UpdateUnitConversionRequest $request, UnitConversion $unitConversion): UnitConversionResource
    {
        $unitConversion->update($request->validated());

        return new UnitConversionResource($unitConversion->load(['from', 'to']));
    }

    /** Delete a unit conversion */
    public function destroy(UnitConversion $unitConversion): Response
    {
        Gate::authorize('delete', $unitConversion);
        $unitConversion->delete();

        return response()->noContent();
    }
}
