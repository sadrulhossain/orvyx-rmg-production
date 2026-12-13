<?php

namespace App\Http\Controllers\Api\V1;

use App\Csv\CsvSheet;
use App\Csv\MachineCsv;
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
    use HandlesCsv;

    /**
     * List machine records
     *
     * `search`, `sort` (prefix `-` to reverse), filters `line_id`, `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Machine::class);

        return MachineResource::collection(ListQuery::get(
            Machine::query()->with(['line', 'floor.building']),
            $request,
            search: ['code', 'name', 'machine_type', 'tag_number'],
            sortable: ['code', 'name', 'machine_type', 'status'],
            filters: ['line_id' => 'integer', 'building_floor_id' => 'integer', 'status' => 'string', 'machine_type' => 'string', 'is_active' => 'boolean'],
            default: 'code',
        ));
    }

    /** Show a machine */
    public function show(Machine $machine): MachineResource
    {
        Gate::authorize('view', $machine);

        return new MachineResource($machine->load(['line', 'floor.building']));
    }

    /** Create a machine */
    public function store(StoreMachineRequest $request): MachineResource
    {
        return new MachineResource(Machine::query()->create($request->validated())->load(['line', 'floor.building']));
    }

    /** Update a machine */
    public function update(UpdateMachineRequest $request, Machine $machine): MachineResource
    {
        $machine->update($request->validated());

        return new MachineResource($machine->load(['line', 'floor.building']));
    }

    /** Delete a machine */
    public function destroy(Machine $machine): Response
    {
        Gate::authorize('delete', $machine);

        $machine->delete();

        return response()->noContent();
    }

    protected function sheet(): CsvSheet
    {
        return new MachineCsv;
    }
}
