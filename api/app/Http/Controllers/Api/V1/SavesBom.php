<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Material;
use App\Models\Order;
use App\Models\Style;
use App\Support\SyncLines;

trait SavesBom
{
    private function copyStyleBom(Order $order): void
    {
        $this->syncBom($order, $order->style->bomLines()->get()
            ->map(fn ($l) => $l->only(['material_id', 'colour_id', 'size_id', 'basis', 'consumption', 'wastage_percent', 'rounding', 'by_colour_set', 'notes']))
            ->values()->all());
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function syncBom(Style|Order $owner, array $lines): void
    {
        $wastage = Material::query()->whereIn('id', array_column($lines, 'material_id'))->pluck('wastage_percent', 'id');

        $lines = array_map(fn (array $line) => [
            'material_id' => (int) $line['material_id'],
            'colour_id' => isset($line['colour_id']) ? (int) $line['colour_id'] : null,
            'size_id' => isset($line['size_id']) ? (int) $line['size_id'] : null,
            'basis' => $line['basis'] ?? 'per_piece',
            'consumption' => $line['consumption'],
            'wastage_percent' => $line['wastage_percent'] ?? $wastage[$line['material_id']],
            'rounding' => $line['rounding'] ?? 'none',
            'by_colour_set' => (bool) ($line['by_colour_set'] ?? false),
            'notes' => $line['notes'] ?? null,
        ], $lines);

        SyncLines::sync($owner->bomLines(), $lines, ['material_id', 'colour_id', 'size_id']);
    }
}
