<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMachineRequest;
use App\Http\Requests\Api\V1\UpdateMachineRequest;
use App\Http\Resources\Api\V1\MachineResource;
use App\Models\Machine;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class MachineController extends Controller
{
    /**
     * List machine records
     *
     * `search`, `sort` (prefix `-` to reverse), filters `line_id`, `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Machine::class);

        return MachineResource::collection(ListQuery::get(
            Machine::query()->with(['line']),
            $request,
            search: ['code', 'name', 'machine_type'],
            sortable: ['code', 'name', 'machine_type'],
            filters: ['line_id' => 'integer', 'is_active' => 'boolean'],
            default: 'code',
        ));
    }

    /** Show a machine */
    public function show(Machine $machine): MachineResource
    {
        Gate::authorize('view', $machine);

        return new MachineResource($machine->load(['line']));
    }

    /** Create a machine */
    public function store(StoreMachineRequest $request): MachineResource
    {
        return new MachineResource(Machine::query()->create($request->validated())->load(['line']));
    }

    /** Update a machine */
    public function update(UpdateMachineRequest $request, Machine $machine): MachineResource
    {
        $machine->update($request->validated());

        return new MachineResource($machine->load(['line']));
    }

    /** Delete a machine */
    public function destroy(Machine $machine): Response
    {
        Gate::authorize('delete', $machine);

        $machine->delete();

        return response()->noContent();
    }
}
