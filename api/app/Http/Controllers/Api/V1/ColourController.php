<?php

namespace App\Http\Controllers\Api\V1;

use App\Csv\ColourCsv;
use App\Csv\CsvSheet;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreColourRequest;
use App\Http\Requests\Api\V1\UpdateColourRequest;
use App\Http\Resources\Api\V1\ColourResource;
use App\Models\Colour;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ColourController extends Controller
{
    use HandlesCsv;

    /**
     * List colour records
     *
     * `search`, `sort` (prefix `-` to reverse), filters `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Colour::class);

        return ColourResource::collection(ListQuery::get(
            Colour::query(),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name'],
            filters: ['is_active' => 'boolean'],
            default: 'name',
        ));
    }

    /** Show a colour */
    public function show(Colour $colour): ColourResource
    {
        Gate::authorize('view', $colour);

        return new ColourResource($colour);
    }

    /** Create a colour */
    public function store(StoreColourRequest $request): ColourResource
    {
        return new ColourResource(Colour::query()->create($request->validated()));
    }

    /** Update a colour */
    public function update(UpdateColourRequest $request, Colour $colour): ColourResource
    {
        $colour->update($request->validated());

        return new ColourResource($colour);
    }

    /** Delete a colour */
    public function destroy(Colour $colour): Response
    {
        Gate::authorize('delete', $colour);

        if (DB::table('style_bom_lines')->where('colour_id', $colour->id)->exists()
            || DB::table('order_bom_lines')->where('colour_id', $colour->id)->exists()
            || DB::table('order_lines')->where('colour_id', $colour->id)->exists()) {
            throw ValidationException::withMessages(['colour' => 'Cannot delete: it is used by styles or orders. Set it inactive instead.']);
        }

        $colour->delete();

        return response()->noContent();
    }

    protected function sheet(): CsvSheet
    {
        return new ColourCsv;
    }
}
