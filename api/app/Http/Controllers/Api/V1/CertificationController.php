<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCertificationRequest;
use App\Http\Requests\Api\V1\UpdateCertificationRequest;
use App\Http\Resources\Api\V1\CertificationResource;
use App\Models\Certification;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CertificationController extends Controller
{
    /**
     * List certification records
     *
     * `search`, `sort` (prefix `-` to reverse), filters `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Certification::class);

        return CertificationResource::collection(ListQuery::get(
            Certification::query(),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name'],
            filters: ['is_active' => 'boolean'],
            default: 'name',
        ));
    }

    /** Show a certification */
    public function show(Certification $certification): CertificationResource
    {
        Gate::authorize('view', $certification);

        return new CertificationResource($certification);
    }

    /** Create a certification */
    public function store(StoreCertificationRequest $request): CertificationResource
    {
        return new CertificationResource(Certification::query()->create($request->validated()));
    }

    /** Update a certification */
    public function update(UpdateCertificationRequest $request, Certification $certification): CertificationResource
    {
        $certification->update($request->validated());

        return new CertificationResource($certification);
    }

    /** Delete a certification */
    public function destroy(Certification $certification): Response
    {
        Gate::authorize('delete', $certification);

        if (array_key_exists($certification->code, config('certifications.defaults'))) {
            throw ValidationException::withMessages(['certification' => 'A standard certification cannot be deleted; set it inactive instead.']);
        }

        if (DB::table('order_certifications')->where('certification_code', $certification->code)->exists()) {
            throw ValidationException::withMessages(['certification' => 'Cannot delete: it is used by styles or orders. Set it inactive instead.']);
        }

        $certification->delete();

        return response()->noContent();
    }
}
