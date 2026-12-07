<?php

namespace App\Http\Controllers\Api\V1;

use App\Csv\BuyerCsv;
use App\Csv\CsvSheet;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreBuyerRequest;
use App\Http\Requests\Api\V1\UpdateBuyerRequest;
use App\Http\Resources\Api\V1\BuyerResource;
use App\Models\Buyer;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BuyerController extends Controller
{
    use HandlesCsv;

    /**
     * List buyer records
     *
     * `search`, `sort` (prefix `-` to reverse), filters `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Buyer::class);

        return BuyerResource::collection(ListQuery::get(
            Buyer::query(),
            $request,
            search: ['code', 'name', 'country', 'contact_person'],
            sortable: ['code', 'name', 'country'],
            filters: ['is_active' => 'boolean'],
            default: 'name',
        ));
    }

    /** Show a buyer */
    public function show(Buyer $buyer): BuyerResource
    {
        Gate::authorize('view', $buyer);

        return new BuyerResource($buyer);
    }

    /** Create a buyer */
    public function store(StoreBuyerRequest $request): BuyerResource
    {
        return new BuyerResource(Buyer::query()->create($request->validated()));
    }

    /** Update a buyer */
    public function update(UpdateBuyerRequest $request, Buyer $buyer): BuyerResource
    {
        $buyer->update($request->validated());

        return new BuyerResource($buyer);
    }

    /** Delete a buyer */
    public function destroy(Buyer $buyer): Response
    {
        Gate::authorize('delete', $buyer);

        if (DB::table('styles')->where('buyer_id', $buyer->id)->exists()
            || DB::table('orders')->where('buyer_id', $buyer->id)->exists()) {
            throw ValidationException::withMessages(['buyer' => 'Cannot delete: it is used by styles or orders. Set it inactive instead.']);
        }

        $buyer->delete();

        return response()->noContent();
    }

    protected function sheet(): CsvSheet
    {
        return new BuyerCsv;
    }
}
