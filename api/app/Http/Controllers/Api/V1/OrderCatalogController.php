<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Style;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class OrderCatalogController extends Controller
{
    /** The fixed lists the style and order screens choose from, as key and label */
    public function __invoke(): JsonResponse
    {
        Gate::authorize('viewAny', Style::class);

        /** @var array<string, array{label: string, next: list<string>}> $statuses */
        $statuses = config('statuses.order.states');

        return response()->json(['data' => [
            'garment_types' => self::options(array_map(fn (array $t) => $t['label'], config('process_templates.defaults'))),
            'order_statuses' => array_map(fn (string $key) => ['value' => $key, ...$statuses[$key]], array_keys($statuses)),
            'stage_types' => self::options(config('process_templates.stage_types')),
            'defect_categories' => self::options(config('defect_codes.categories')),
            'defect_severities' => self::options(config('defect_codes.severities')),
            'packing_methods' => self::options(config('orders.packing_methods')),
            'bom_bases' => self::options(config('orders.bom_bases')),
            'roundings' => self::options(config('orders.roundings')),
            'currencies' => self::options(config('orders.currencies')),
            'document_kinds' => self::options(config('orders.document_kinds')),
            'max_upload_mb' => config('uploads.max_mb'),
        ]]);
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $labels): array
    {
        return array_map(fn (string $key) => ['value' => $key, 'label' => $labels[$key]], array_keys($labels));
    }
}
