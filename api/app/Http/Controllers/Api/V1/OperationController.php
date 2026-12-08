<?php

namespace App\Http\Controllers\Api\V1;

use App\Csv\CsvSheet;
use App\Csv\OperationCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreOperationRequest;
use App\Http\Requests\Api\V1\UpdateOperationRequest;
use App\Http\Resources\Api\V1\OperationResource;
use App\Models\DefectEntry;
use App\Models\Operation;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OperationController extends Controller
{
    use HandlesCsv;

    /**
     * List operation records
     *
     * `search`, `sort` (prefix `-` to reverse), filters `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Operation::class);

        return OperationResource::collection(ListQuery::get(
            Operation::query(),
            $request,
            search: ['code', 'name', 'machine_type'],
            sortable: ['code', 'name', 'smv'],
            filters: ['is_active' => 'boolean'],
            default: 'code',
        ));
    }

    /** Show a operation */
    public function show(Operation $operation): OperationResource
    {
        Gate::authorize('view', $operation);

        return new OperationResource($operation);
    }

    /** Create a operation */
    public function store(StoreOperationRequest $request): OperationResource
    {
        return new OperationResource(Operation::query()->create($request->validated()));
    }

    /** Update a operation */
    public function update(UpdateOperationRequest $request, Operation $operation): OperationResource
    {
        $operation->update($request->validated());

        return new OperationResource($operation);
    }

    /** Delete a operation */
    public function destroy(Operation $operation): Response
    {
        Gate::authorize('delete', $operation);

        if ($operation->breakdowns()->exists()) {
            throw ValidationException::withMessages(['operation' => 'Cannot delete: style operation breakdowns use it. Set it inactive instead.']);
        }

        if (DefectEntry::query()->where('operation_id', $operation->id)->exists()) {
            throw ValidationException::withMessages(['operation' => 'Cannot delete: defects name it. Set it inactive instead.']);
        }

        $operation->delete();

        return response()->noContent();
    }

    protected function sheet(): CsvSheet
    {
        return new OperationCsv;
    }
}
