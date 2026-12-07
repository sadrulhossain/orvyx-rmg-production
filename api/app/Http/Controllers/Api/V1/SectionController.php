<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreSectionRequest;
use App\Http\Requests\Api\V1\UpdateSectionRequest;
use App\Http\Resources\Api\V1\SectionResource;
use App\Models\Section;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SectionController extends Controller
{
    /**
     * List section records
     *
     * `search`, `sort` (prefix `-` to reverse), filters `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Section::class);

        return SectionResource::collection(ListQuery::get(
            Section::query(),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name'],
            filters: ['is_active' => 'boolean'],
            default: 'code',
        ));
    }

    /** Show a section */
    public function show(Section $section): SectionResource
    {
        Gate::authorize('view', $section);

        return new SectionResource($section);
    }

    /** Create a section */
    public function store(StoreSectionRequest $request): SectionResource
    {
        return new SectionResource(Section::query()->create($request->validated()));
    }

    /** Update a section */
    public function update(UpdateSectionRequest $request, Section $section): SectionResource
    {
        $section->update($request->validated());

        return new SectionResource($section);
    }

    /** Delete a section */
    public function destroy(Section $section): Response
    {
        Gate::authorize('delete', $section);

        if ($section->lines()->exists()) {
            throw ValidationException::withMessages(['section' => 'Cannot delete: lines belong to this section. Set it inactive instead.']);
        }

        $section->delete();

        return response()->noContent();
    }
}
