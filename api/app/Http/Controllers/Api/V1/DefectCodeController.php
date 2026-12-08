<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDefectCodeRequest;
use App\Http\Requests\Api\V1\UpdateDefectCodeRequest;
use App\Http\Resources\Api\V1\DefectCodeResource;
use App\Models\DefectCode;
use App\Models\DefectEntry;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DefectCodeController extends Controller
{
    /**
     * List defect codes
     *
     * `search`, `sort` (prefix `-` to reverse), filters `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', DefectCode::class);

        return DefectCodeResource::collection(ListQuery::get(
            DefectCode::query(),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name'],
            filters: ['is_active' => 'boolean'],
            default: 'code',
        ));
    }

    /** Show a defect code */
    public function show(DefectCode $defectCode): DefectCodeResource
    {
        Gate::authorize('view', $defectCode);

        return new DefectCodeResource($defectCode);
    }

    /** Create a defect code */
    public function store(StoreDefectCodeRequest $request): DefectCodeResource
    {
        return new DefectCodeResource(DefectCode::query()->create($request->validated()));
    }

    /** Update a defect code */
    public function update(UpdateDefectCodeRequest $request, DefectCode $defectCode): DefectCodeResource
    {
        $defectCode->update($request->validated());

        return new DefectCodeResource($defectCode);
    }

    /** Delete a defect code */
    public function destroy(DefectCode $defectCode): Response
    {
        Gate::authorize('delete', $defectCode);

        if (array_key_exists($defectCode->code, config('defect_codes.defaults'))) {
            throw ValidationException::withMessages(['defect_code' => 'A standard defect code cannot be deleted; set it inactive instead.']);
        }

        if (DefectEntry::query()->where('defect_code', $defectCode->code)->exists()) {
            throw ValidationException::withMessages(['defect_code' => 'Cannot delete: defects are recorded with it. Set it inactive instead.']);
        }

        $defectCode->delete();

        return response()->noContent();
    }
}
