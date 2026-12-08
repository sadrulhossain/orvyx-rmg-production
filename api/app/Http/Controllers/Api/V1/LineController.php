<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreLineRequest;
use App\Http\Requests\Api\V1\UpdateLineRequest;
use App\Http\Resources\Api\V1\LineResource;
use App\Models\DefectEntry;
use App\Models\Line;
use App\Models\LineHourOutput;
use App\Models\StageCount;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LineController extends Controller
{
    /**
     * List line records
     *
     * `search`, `sort` (prefix `-` to reverse), filters `section_id`, `is_active`, and `all=1` to skip paging.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Line::class);

        return LineResource::collection(ListQuery::get(
            Line::query()->with(['section', 'machines']),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name'],
            filters: ['section_id' => 'integer', 'is_active' => 'boolean'],
            default: 'code',
        ));
    }

    /** Show a line */
    public function show(Line $line): LineResource
    {
        Gate::authorize('view', $line);

        return new LineResource($line->load(['section', 'machines']));
    }

    /** Create a line */
    public function store(StoreLineRequest $request): LineResource
    {
        return new LineResource(Line::query()->create($request->validated())->load(['section', 'machines']));
    }

    /** Update a line */
    public function update(UpdateLineRequest $request, Line $line): LineResource
    {
        $line->update($request->validated());

        return new LineResource($line->load(['section', 'machines']));
    }

    /** Delete a line */
    public function destroy(Line $line): Response
    {
        Gate::authorize('delete', $line);

        if ($line->machines()->exists()) {
            throw ValidationException::withMessages(['line' => 'Cannot delete: machines stand on this line. Set it inactive instead.']);
        }

        if ($line->allocations()->exists()) {
            throw ValidationException::withMessages(['line' => 'Cannot delete: orders are loaded on this line. Set it inactive instead.']);
        }

        if ($line->lays()->exists()) {
            throw ValidationException::withMessages(['line' => 'Cannot delete: lays were cut here. Set it inactive instead.']);
        }

        if (StageCount::query()->where('line_id', $line->id)->exists() || DefectEntry::query()->where('line_id', $line->id)->exists()
            || LineHourOutput::query()->where('line_id', $line->id)->exists()) {
            throw ValidationException::withMessages(['line' => 'Cannot delete: floor work is recorded on this line. Set it inactive instead.']);
        }

        $line->delete();

        return response()->noContent();
    }
}
