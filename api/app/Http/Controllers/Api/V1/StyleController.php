<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveBomRequest;
use App\Http\Requests\Api\V1\StoreStyleRequest;
use App\Http\Requests\Api\V1\UpdateStyleRequest;
use App\Http\Resources\Api\V1\StyleResource;
use App\Models\Style;
use App\Services\DocumentStore;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StyleController extends Controller
{
    use SavesBom;

    private const DETAIL = ['buyer', 'bomLines.material.unit', 'documents'];

    /** List styles */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Style::class);

        return StyleResource::collection(ListQuery::get(
            Style::query()->with('buyer'),
            $request,
            search: ['code', 'name'],
            sortable: ['code', 'name'],
            filters: ['buyer_id' => 'integer', 'is_active' => 'boolean'],
            default: 'code',
        ));
    }

    /** Show a style with its bill of materials and files */
    public function show(Style $style): StyleResource
    {
        Gate::authorize('view', $style);

        return new StyleResource($style->load(self::DETAIL));
    }

    /** Create a style */
    public function store(StoreStyleRequest $request): StyleResource
    {
        return new StyleResource(Style::query()->create($request->validated())->load(self::DETAIL));
    }

    /** Update a style */
    public function update(UpdateStyleRequest $request, Style $style): StyleResource
    {
        $style->update($request->validated());

        return new StyleResource($style->load(self::DETAIL));
    }

    /**
     * Replace the bill of materials
     *
     * Orders keep the copy they took when they were created.
     */
    public function bom(SaveBomRequest $request, Style $style): StyleResource
    {
        $this->syncBom($style, $request->validated('lines'));

        return new StyleResource($style->load(self::DETAIL));
    }

    /** Delete a style that has no orders */
    public function destroy(Style $style, DocumentStore $documents): Response
    {
        Gate::authorize('delete', $style);

        if ($style->orders()->exists()) {
            throw ValidationException::withMessages(['style' => 'Cannot delete: the style has orders. Set it inactive instead.']);
        }

        $documents->deleteAll($style->documents()->get());
        $style->delete();

        return response()->noContent();
    }
}
