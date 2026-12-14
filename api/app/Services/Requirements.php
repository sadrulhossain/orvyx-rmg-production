<?php

namespace App\Services;

use App\Models\Material;
use App\Models\Order;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Material requirements of an order from its bill of materials, in exact decimals.
 *
 * Per line: quantity by basis (per piece, per batch, per order) x (1 + wastage), then the line's rounding rule.
 * A figure is kept with its inputs and the quantity lost to rounding.
 */
class Requirements
{
    private const SCALE = 8;

    /**
     * @return list<array{material_id: int, required_quantity: string, raw_quantity: string, rounding_loss: string, purchase_quantity: string|null, purchase_unit_id: int|null, inputs: list<array<string, mixed>>}>
     */
    public function forOrder(Order $order, int $batchSize): array
    {
        $lines = $order->lines()->get(['colour_id', 'size_id', 'quantity']);
        $total = $lines->sum('quantity');
        $colours = $lines->pluck('colour_id')->unique()->count();
        $perColour = $lines->groupBy('colour_id')->map(fn ($g) => (int) $g->sum('quantity'));
        $batches = BigDecimal::of((string) (int) ceil($total / max($batchSize, 1)));
        $materials = Material::query()->whereIn('id', $order->bomLines()->pluck('material_id'))->get()->keyBy('id');

        $result = [];

        foreach ($order->bomLines()->orderBy('material_id')->orderBy('id')->get() as $line) {
            $pieces = (int) $lines
                ->filter(fn ($l) => ($line->colour_id === null || $l->colour_id === $line->colour_id) && ($line->size_id === null || $l->size_id === $line->size_id))
                ->sum('quantity');

            if ($pieces === 0) {
                continue;
            }

            $material = $materials[$line->material_id];
            $lineBatches = $this->batchesFor($line->by_colour_set, $line->colour_id, $batches, $colours, $perColour, $total);
            $raw = $this->raw($line->basis, BigDecimal::of($line->consumption), $pieces, $lineBatches)
                ->multipliedBy(BigDecimal::of($line->wastage_percent)->dividedBy(100, self::SCALE)->plus(1));
            $rounded = $this->round($raw, $line->rounding, $material);

            $result[$line->material_id]['inputs'][] = [
                'basis' => $line->basis,
                'consumption' => $line->consumption,
                'wastage_percent' => $line->wastage_percent,
                'rounding' => $line->rounding,
                'colour_id' => $line->colour_id,
                'size_id' => $line->size_id,
                'pieces' => $pieces,
                'batches' => (string) $lineBatches->toScale(4, RoundingMode::HalfUp),
                'raw' => (string) $raw->toScale(4, RoundingMode::Up),
                'rounded' => (string) $rounded->toScale(4, RoundingMode::Up),
            ];
            $result[$line->material_id]['raw'] = ($result[$line->material_id]['raw'] ?? BigDecimal::zero())->plus($raw);
            $result[$line->material_id]['rounded'] = ($result[$line->material_id]['rounded'] ?? BigDecimal::zero())->plus($rounded);
        }

        $rows = [];

        foreach ($result as $materialId => $r) {
            $material = $materials[$materialId];
            $factor = $material->purchase_factor === null ? null : BigDecimal::of((string) $material->purchase_factor);
            $required = $r['rounded']->toScale(4, RoundingMode::Up);

            $rows[] = [
                'material_id' => (int) $materialId,
                'required_quantity' => (string) $required,
                'raw_quantity' => (string) $r['raw']->toScale(4, RoundingMode::Up),
                'rounding_loss' => (string) $r['rounded']->minus($r['raw'])->toScale(4, RoundingMode::HalfUp),
                'purchase_quantity' => $factor?->isPositive() ? (string) $required->dividedBy($factor, 4, RoundingMode::HalfUp) : null,
                'purchase_unit_id' => $factor?->isPositive() ? $material->purchase_unit_id : null,
                'inputs' => $r['inputs'],
            ];
        }

        usort($rows, fn (array $a, array $b) => $a['material_id'] <=> $b['material_id']);

        return $rows;
    }

    /**
     * Batches of the pack: all of them, the share of one colour, or one of each colour (total divided by the colours).
     *
     * @param  Collection<int, int>  $perColour
     */
    private function batchesFor(bool $bySet, ?int $colourId, BigDecimal $batches, int $colours, Collection $perColour, int $total): BigDecimal
    {
        if ($bySet) {
            return $batches->dividedBy(max($colours, 1), self::SCALE, RoundingMode::HalfUp);
        }

        if ($colourId !== null) {
            return $batches->multipliedBy((int) ($perColour[$colourId] ?? 0))->dividedBy(max($total, 1), self::SCALE, RoundingMode::HalfUp);
        }

        return $batches;
    }

    private function raw(string $basis, BigDecimal $consumption, int $pieces, BigDecimal $batches): BigDecimal
    {
        return match ($basis) {
            'per_batch' => $consumption->multipliedBy($batches),
            'per_order' => $consumption,
            default => $consumption->multipliedBy($pieces),
        };
    }

    private function round(BigDecimal $raw, string $rule, Material $material): BigDecimal
    {
        return match ($rule) {
            'up' => $raw->toScale(0, RoundingMode::Up),
            'nearest_100' => $raw->dividedBy(100, 0, RoundingMode::HalfUp)->multipliedBy(100),
            'nearest_1000' => $raw->dividedBy(1000, 0, RoundingMode::HalfUp)->multipliedBy(1000),
            'purchase_unit' => $this->purchaseUnits($raw, $material),
            default => $raw->toScale(4, RoundingMode::Up),
        };
    }

    private function purchaseUnits(BigDecimal $raw, Material $material): BigDecimal
    {
        if ($material->purchase_factor === null || BigDecimal::of((string) $material->purchase_factor)->isZero()) {
            throw ValidationException::withMessages(['order' => "{$material->code} is rounded to a purchase unit, but the item has no unit conversion."]);
        }

        $factor = BigDecimal::of((string) $material->purchase_factor);

        return $raw->dividedBy($factor, 0, RoundingMode::Up)->multipliedBy($factor);
    }
}
