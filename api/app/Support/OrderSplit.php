<?php

namespace App\Support;

/** Splits an order quantity across colours, then each colour across sizes by the batch ratio. Whole pieces, exact totals. */
final class OrderSplit
{
    /**
     * @param  list<int>  $colours
     * @param  array<int, int>  $ratio  size id => pieces in one batch
     * @param  array<int, int>  $perColour  optional colour id => pieces; equal shares when empty
     * @return list<array{colour_id: int, size_id: int, quantity: int}>
     */
    public static function lines(int $total, array $colours, array $ratio, array $perColour = []): array
    {
        $shares = $perColour !== [] ? $perColour : self::share($total, array_fill_keys($colours, 1));
        $rows = [];

        foreach ($colours as $colour) {
            foreach (self::share((int) $shares[$colour], $ratio) as $size => $quantity) {
                if ($quantity > 0) {
                    $rows[] = ['colour_id' => $colour, 'size_id' => $size, 'quantity' => $quantity];
                }
            }
        }

        return $rows;
    }

    /**
     * Largest-remainder split of `$total` by weights; the shares add up to the total.
     *
     * @param  array<int, int>  $weights
     * @return array<int, int>
     */
    public static function share(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        $out = [];
        $rest = [];

        foreach ($weights as $key => $weight) {
            $out[$key] = intdiv($total * $weight, $sum);
            $rest[$key] = ($total * $weight) % $sum;
        }

        $left = $total - array_sum($out);
        arsort($rest);

        foreach (array_keys($rest) as $key) {
            if ($left-- <= 0) {
                break;
            }

            $out[$key]++;
        }

        return $out;
    }
}
