<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDocumentRequest;
use App\Http\Resources\Api\V1\DocumentResource;
use App\Models\Document;
use App\Models\Order;
use App\Models\Style;
use App\Services\DocumentStore;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function __construct(private readonly DocumentStore $documents) {}

    /** Attach a file to a style */
    public function storeForStyle(StoreDocumentRequest $request, Style $style): DocumentResource
    {
        return new DocumentResource($this->documents->store($request->file('file'), $request->validated('kind'), ['style_id' => $style->id]));
    }

    /** Attach a file to an order */
    public function storeForOrder(StoreDocumentRequest $request, Order $order): DocumentResource
    {
        return new DocumentResource($this->documents->store($request->file('file'), $request->validated('kind'), ['order_id' => $order->id]));
    }

    /** Download an attachment */
    public function download(Document $document): StreamedResponse
    {
        Gate::authorize('view', $document->style ?? $document->order);

        return $this->documents->download($document);
    }

    /** Delete an attachment */
    public function destroy(Document $document): Response
    {
        Gate::authorize('update', $document->style ?? $document->order);
        $this->documents->deleteAll(collect([$document]));

        return response()->noContent();
    }
}
