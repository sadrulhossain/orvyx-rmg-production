<?php

namespace App\Http\Controllers\Api\V1;

use App\Csv\CsvSheet;
use App\Csv\SizeCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreSizeRequest;
use App\Http\Requests\Api\V1\UpdateSizeRequest;
use App\Http\Resources\Api\V1\SizeResource;
use App\Models\Size;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SizeController extends Controller
{
    use HandlesCsv;

    /**
     * List size records
     *
     * `search`, `sort` (prefix `-` to reverse), filters `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Size::class);

        return SizeResource::collection(ListQuery::get(
            Size::query(),
            $request,
            search: ['code', 'name'],
            sortable: ['sort_order', 'code', 'name'],
            filters: ['is_active' => 'boolean'],
            default: 'sort_order',
        ));
    }

    /** Show a size */
    public function show(Size $size): SizeResource
    {
        Gate::authorize('view', $size);

        return new SizeResource($size);
    }

    /** Create a size */
    public function store(StoreSizeRequest $request): SizeResource
    {
        return new SizeResource(Size::query()->create($request->validated()));
    }

    /** Update a size */
    public function update(UpdateSizeRequest $request, Size $size): SizeResource
    {
        $size->update($request->validated());

        return new SizeResource($size);
    }

    /** Delete a size */
    public function destroy(Size $size): Response
    {
        Gate::authorize('delete', $size);

        if (DB::table('style_bom_lines')->where('size_id', $size->id)->exists()
            || DB::table('order_bom_lines')->where('size_id', $size->id)->exists()
            || DB::table('order_lines')->where('size_id', $size->id)->exists()) {
            throw ValidationException::withMessages(['size' => 'Cannot delete: it is used by styles or orders. Set it inactive instead.']);
        }

        $size->delete();

        return response()->noContent();
    }

    protected function sheet(): CsvSheet
    {
        return new SizeCsv;
    }
}
