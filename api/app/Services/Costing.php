<?php

namespace App\Services;

use App\Models\Quotation;
use App\Models\QuotationLine;
use App\Models\StyleBomLine;
use App\Support\Money;
use App\Support\OrderSplit;
use App\Support\Settings;
use App\Support\SyncLines;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The price of one batch: goods (bill of materials and lump sums) + cost of manufacturing + profit.
 * All money is the stored integer (see Money); no float is involved.
 */
class Costing
{
    private const SCALE = 8;

    /**
     * Writes the sheet of a draft quotation. Goods amounts are quantity x unit price.
     *
     * @param  list<array<string, mixed>>  $goods
     * @param  list<array<string, mixed>>  $lumps
     * @param  array<string, string|int|float|null>  $costs  cost head key => amount per batch
     */
    public function save(Quotation $quotation, array $goods, array $lumps, array $costs): void
    {
        $rows = [];

        foreach ($goods as $i => $line) {
            $price = Money::toStored((string) $line['unit_price']);
            $rows[] = $this->row('goods', $i + 1, [
                'material_id' => isset($line['material_id']) ? (int) $line['material_id'] : null,
                'description' => $line['description'] ?? null,
                'unit_label' => $line['unit_label'] ?? null,
                'quantity' => (string) $line['quantity'],
                'unit_price' => $price,
                'amount' => BigDecimal::of((string) $line['quantity'])->multipliedBy($price)->toScale(0, RoundingMode::HalfUp)->toInt(),
            ]);
        }

        foreach ($lumps as $i => $line) {
            $rows[] = $this->row('lump', $i + 1, ['description' => $line['description'], 'amount' => Money::toStored((string) $line['amount'])]);
        }

        foreach (array_keys(config('quotations.cost_heads')) as $i => $key) {
            $rows[] = $this->row('cost', $i + 1, ['cost_key' => $key, 'amount' => Money::toStored((string) ($costs[$key] ?? '0'))]);
        }

        SyncLines::sync($quotation->lines(), $rows, ['kind', 'position']);
    }

    /**
     * The style's bill of materials as quantities for one batch, without prices. The requirement rounding rules are
     * not applied: they belong to the whole order.
     *
     * @return list<array<string, mixed>>
     */
    public function goodsFromStyle(Quotation $quotation): array
    {
        $batch = (int) config('production.batch_size');
        $bom = StyleBomLine::query()->with('material.unit')->where('style_id', $quotation->style_id)->orderBy('id')->get();
        $ratio = $quotation->size_ratio ?? [];
        $pieces = $this->breakdown($quotation);
        $total = array_sum(array_column($pieces, 'quantity'));
        $rows = [];

        foreach ($bom as $line) {
            $same = $bom->where('material_id', $line->material_id);
            // Share of a colour or size in a batch: from the breakdown, else equal shares of those listed for the item.
            $colourShare = BigDecimal::one();

            if ($line->colour_id !== null) {
                $colourShare = $total > 0
                    ? $this->divide((int) array_sum(array_map(fn (array $p) => $p['colour_id'] === $line->colour_id ? $p['quantity'] : 0, $pieces)), $total)
                    : $this->divide(1, $same->pluck('colour_id')->filter()->unique()->count());
            }

            $sizeShare = BigDecimal::one();

            if ($line->size_id !== null) {
                $sizeShare = $ratio !== []
                    ? $this->divide((int) ($ratio[$line->size_id] ?? 0), $batch)
                    : $this->divide(1, $same->pluck('size_id')->filter()->unique()->count());
            }

            $factor = match ($line->basis) {
                'per_batch' => $line->by_colour_set ? $this->divide(1, count($quotation->colours ?? [])) : $colourShare,
                'per_order' => $this->divide(1, $this->batches($quotation)),
                default => $colourShare->multipliedBy($sizeShare)->multipliedBy($batch),
            };
            $quantity = BigDecimal::of($line->consumption)->multipliedBy($factor)
                ->multipliedBy(BigDecimal::of($line->wastage_percent)->dividedBy(100, self::SCALE)->plus(1))
                ->toScale(4, RoundingMode::HalfUp);

            if ($quantity->isZero()) {
                continue;
            }

            $rows[] = [
                'material_id' => $line->material_id,
                'description' => $line->material->name,
                'unit_label' => $line->material->unit->code,
                'quantity' => (string) $quantity,
                'unit_price' => '0',
            ];
        }

        return $rows;
    }

    /** @return array<string, string> saved cost heads in the quotation's currency */
    public function defaultCosts(Quotation $quotation): array
    {
        /** @var array{currency?: string, exchange_rate?: string, heads?: array<string, string>} $saved */
        $saved = Settings::get('quotation_cost_defaults') ?? [];
        $heads = $saved['heads'] ?? [];

        if (($saved['currency'] ?? $quotation->currency) !== $quotation->currency) {
            $heads = array_map(fn (string $a) => Money::toAmount(Money::convert(Money::toStored($a), (string) ($saved['exchange_rate'] ?? '1'), $quotation->exchange_rate)), $heads);
        }

        return $heads;
    }

    public function saveDefaultCosts(Quotation $quotation): void
    {
        Settings::set(['quotation_cost_defaults' => [
            'currency' => $quotation->currency,
            'exchange_rate' => $quotation->exchange_rate,
            'heads' => $quotation->lines()->where('kind', 'cost')->orderBy('position')->get()
                ->mapWithKeys(fn (QuotationLine $l) => [(string) $l->cost_key => Money::toAmount($l->amount)])->all(),
        ]]);
    }

    /**
     * Totals per batch and for the order, in stored units.
     *
     * @return array{goods: int, manufacturing: int, profit: int, batch_price: int, unit_price: int, quoted_unit_price: int, quoted_batch_price: int, order_value: int}
     */
    public function totals(Quotation $quotation): array
    {
        $batch = (int) config('production.batch_size');
        $lines = $quotation->lines()->get(['kind', 'amount']);
        $goods = (int) $lines->whereIn('kind', ['goods', 'lump'])->sum('amount');
        $manufacturing = (int) $lines->where('kind', 'cost')->sum('amount');
        $profit = $quotation->profit_percent !== null
            ? BigDecimal::of($quotation->profit_percent)->multipliedBy($goods + $manufacturing)->dividedBy(100, 0, RoundingMode::HalfUp)->toInt()
            : (int) $quotation->profit_amount;
        $price = $quotation->batch_price ?? $goods + $manufacturing + $profit;
        $step = Money::toStored((string) config('quotations.price_step'));
        // Rounded up from the exact batch price, so the unit price is never rounded twice.
        $quoted = $quotation->unit_price ?? BigDecimal::of($price)->dividedBy($batch * $step, 0, RoundingMode::Up)->toInt() * $step;

        return [
            'goods' => $goods,
            'manufacturing' => $manufacturing,
            'profit' => $profit,
            'batch_price' => $price,
            'unit_price' => BigDecimal::of($price)->dividedBy($batch, 0, RoundingMode::HalfUp)->toInt(),
            'quoted_unit_price' => $quoted,
            'quoted_batch_price' => $quoted * $batch,
            'order_value' => $quoted * $quotation->order_quantity,
        ];
    }

    /**
     * Lines needed = quantity / (days x hours x normal rate per line), for information, and what the lines
     * required would produce at that rate.
     *
     * @return array{hours: int, lines_needed: string|null, capacity: int|null}
     */
    public function linesNeeded(Quotation $quotation): array
    {
        $hours = (int) Settings::get('production_hours_per_day');
        $perLine = $quotation->production_days * $hours * (int) $quotation->normal_rate;

        return [
            'hours' => $hours,
            'lines_needed' => $perLine > 0 ? (string) BigDecimal::of($quotation->order_quantity)->dividedBy($perLine, 2, RoundingMode::HalfUp) : null,
            'capacity' => $perLine > 0 && $quotation->lines_required !== null ? $perLine * $quotation->lines_required : null,
        ];
    }

    /**
     * The colour and size breakdown, the same split an order uses.
     *
     * @return list<array{colour_id: int, size_id: int, quantity: int}>
     */
    public function breakdown(Quotation $quotation): array
    {
        if (empty($quotation->colours) || empty($quotation->size_ratio)) {
            return [];
        }

        $perColour = [];

        foreach ($quotation->colours as $c) {
            if ($c['quantity'] !== null) {
                $perColour[$c['colour_id']] = $c['quantity'];
            }
        }

        return OrderSplit::lines($quotation->order_quantity, array_column($quotation->colours, 'colour_id'), $quotation->size_ratio, $perColour);
    }

    public function batches(Quotation $quotation): int
    {
        return (int) ceil($quotation->order_quantity / max((int) config('production.batch_size'), 1));
    }

    private function divide(int $a, int $b): BigDecimal
    {
        return BigDecimal::of($a)->dividedBy(max($b, 1), self::SCALE, RoundingMode::HalfUp);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function row(string $kind, int $position, array $values): array
    {
        return [
            'kind' => $kind, 'position' => $position, 'cost_key' => null, 'material_id' => null, 'description' => null,
            'unit_label' => null, 'quantity' => null, 'unit_price' => null, 'amount' => 0, ...$values,
        ];
    }
}
