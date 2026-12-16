<?php

namespace App\Services;

use App\Models\Bundle;
use App\Models\Lay;
use App\Models\Order;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cutting a lay turns its plies into numbered bundles of one size and one shade lot. */
class Cutting
{
    public function __construct(private readonly ProcessTemplates $templates, private readonly FloorTracking $floor) {}

    /** Records the lay as cut and makes its bundles. The first cut puts the order in production. */
    public function cut(Lay $lay): void
    {
        DB::transaction(function () use ($lay): void {
            $order = Order::query()->lockForUpdate()->findOrFail($lay->order_id);
            $lay = Lay::query()->with('rolls')->findOrFail($lay->id);

            $this->requireCuttable($order);

            if ($lay->status !== 'draft') {
                throw ValidationException::withMessages(['lay' => 'This lay is already cut.']);
            }

            $number = (int) $order->bundles()->max('number');
            $now = now();
            $rows = [];

            $this->requireApproval($order);

            // One bundle for each piece position of a size on the marker, holding that piece from every ply.
            // A bundle never mixes shades: each shade lot is its own run of ply numbers.
            $first = 1;

            foreach ($lay->rolls->sortBy('id')->groupBy('shade_lot') as $shade => $rolls) {
                $plies = (int) $rolls->sum('plies');

                foreach ($lay->ratio as $marker) {
                    for ($position = 1; $position <= $marker['pieces']; $position++) {
                        $rows[] = [
                            'order_id' => $order->id, 'lay_id' => $lay->id, 'number' => ++$number,
                            'colour_id' => $lay->colour_id, 'size_id' => $marker['size_id'], 'marker_position' => $position,
                            'shade_lot' => (string) $shade, 'first_piece' => $first, 'quantity' => $plies,
                            'created_at' => $now, 'updated_at' => $now,
                        ];
                    }
                }

                $first += $plies;

                if (count($rows) > config('orders.max_batches')) {
                    throw ValidationException::withMessages(['lay' => 'This lay would make too many bundles. Split it.']);
                }
            }

            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('bundles')->insert($chunk);
            }

            $lay->update(['status' => 'cut']);

            if ($order->status === 'planned') {
                $order->update(['status' => 'in_production']);
            }

            // Bulk writes skip model events, so the audit entry is written here.
            Audit::record('bundles_cut', $lay, [], ['bundles' => count($rows), 'pieces' => array_sum(array_column($rows, 'quantity'))]);
        });
    }

    /** Takes back a cut entered by mistake. Refused once anything is recorded against its bundles. */
    public function reopen(Lay $lay): void
    {
        DB::transaction(function () use ($lay): void {
            $order = Order::query()->lockForUpdate()->findOrFail($lay->order_id);
            $lay->refresh();

            $this->requireCuttable($order);

            if ($lay->status !== 'cut') {
                throw ValidationException::withMessages(['lay' => 'This lay is not cut.']);
            }

            $used = fn (string $table) => DB::table($table)->whereIn('bundle_id', $lay->bundles()->select('id'))->exists();

            if ($used('bundle_events') || $used('stage_counts') || $used('defect_entries')) {
                throw ValidationException::withMessages(['lay' => 'Work is already recorded against these bundles.']);
            }

            Audit::record('bundles_removed', $lay, ['bundles' => $lay->bundles()->count()], []);
            $lay->bundles()->delete();
            $lay->update(['status' => 'draft']);
            // Later stages may already count on these pieces.
            $this->floor->check($order);
        });
    }

    public function requireCuttable(Order $order): void
    {
        if (! in_array($order->status, ['planned', 'in_production'], true)) {
            throw ValidationException::withMessages(['order' => 'Cutting is for planned orders and orders in production.']);
        }

        if (! collect($this->templates->active($order))->contains('type', 'cutting')) {
            throw ValidationException::withMessages(['order' => 'This order has no cutting stage.']);
        }
    }

    /** Cutting starts only once the buyer has approved; nothing else is checked. */
    public function requireApproval(Order $order): void
    {
        if ($order->approval_date === null) {
            throw ValidationException::withMessages(['order' => 'Record the buyer approval on the order before cutting.']);
        }
    }

    /**
     * Numbers of the defective pieces must be pieces of the bundle, one for each piece reported.
     *
     * @param  list<int|string>|null  $numbers
     * @return list<int>|null
     */
    public static function pieceNumbers(?Bundle $bundle, ?array $numbers, int $quantity): ?array
    {
        if ($numbers === null || $numbers === []) {
            return null;
        }

        $refuse = fn (string $message) => throw ValidationException::withMessages(['piece_numbers' => $message]);

        if ($bundle === null) {
            $refuse('Piece numbers need a bundle.');
        }

        $numbers = array_values(array_unique(array_map('intval', $numbers)));
        sort($numbers);

        if (count($numbers) !== $quantity) {
            $refuse("Give {$quantity} different piece numbers, one for each defective piece.");
        }

        if ($numbers[0] < $bundle->first_piece || end($numbers) > $bundle->lastPiece()) {
            $refuse("This bundle holds pieces {$bundle->first_piece} to {$bundle->lastPiece()}.");
        }

        return $numbers;
    }

    /**
     * Pieces cut against ordered, per colour and size.
     *
     * @return array<int, object>
     */
    public function counts(Order $order): array
    {
        return DB::select(<<<'SQL'
            select coalesce(o.colour_id, c.colour_id) as colour_id, coalesce(o.size_id, c.size_id) as size_id,
                   coalesce(o.quantity, 0) as ordered, coalesce(c.quantity, 0) as cut
            from (select colour_id, size_id, quantity from order_lines where order_id = ?) o
            full join (select colour_id, size_id, sum(quantity) as quantity from bundles where order_id = ? group by colour_id, size_id) c
                on c.colour_id = o.colour_id and c.size_id = o.size_id
            order by 1, 2
            SQL, [$order->id, $order->id]);
    }

    /**
     * Fabric used (rolls and panel replacements) against what the bill of materials allows for the pieces cut.
     *
     * @return array<int, object>
     */
    public function fabric(Order $order): array
    {
        return DB::select(<<<'SQL'
            with cut_fabric as (select distinct material_id from lays where order_id = ?),
            allowed as (
                select b.material_id, sum(b.consumption * u.quantity * (1 + b.wastage_percent / 100)) as quantity
                from order_bom_lines b
                join bundles u on u.order_id = b.order_id
                    and (b.colour_id is null or b.colour_id = u.colour_id)
                    and (b.size_id is null or b.size_id = u.size_id)
                join lays l on l.id = u.lay_id and l.material_id = b.material_id
                where b.order_id = ?
                group by b.material_id
            ),
            used as (
                select l.material_id, sum(r.fabric_used) as quantity
                from lays l join lay_rolls r on r.lay_id = l.id
                where l.order_id = ? and l.status = 'cut'
                group by l.material_id
            ),
            cut_length as (
                select material_id, sum(coalesce(fabric_cut, marker_length * (select sum(plies) from lay_rolls where lay_id = lays.id))) as quantity
                from lays
                where order_id = ? and status = 'cut'
                group by material_id
            ),
            allowance as (
                select material_id, max(wastage_percent) as percent from order_bom_lines where order_id = ? group by material_id
            ),
            replaced as (
                select l.material_id, sum(e.fabric_used) as quantity
                from lays l join bundles u on u.lay_id = l.id join bundle_events e on e.bundle_id = u.id
                where l.order_id = ?
                group by l.material_id
            )
            select m.id as material_id, m.code, m.name, n.code as unit_code,
                   coalesce(a.quantity, 0)::numeric(18,4) as allowed,
                   (coalesce(d.quantity, 0) + coalesce(p.quantity, 0))::numeric(18,4) as used,
                   (coalesce(a.quantity, 0) - coalesce(d.quantity, 0) - coalesce(p.quantity, 0))::numeric(18,4) as balance,
                   coalesce(c.quantity, 0)::numeric(18,4) as cut,
                   round((coalesce(d.quantity, 0) + coalesce(p.quantity, 0) - coalesce(c.quantity, 0)) * 100
                       / nullif(coalesce(d.quantity, 0) + coalesce(p.quantity, 0), 0), 2)::numeric(7,2) as wastage_percent,
                   coalesce(w.percent, 0)::numeric(5,2) as allowance_percent
            from cut_fabric f
            join materials m on m.id = f.material_id
            join units n on n.id = m.unit_id
            left join allowed a on a.material_id = m.id
            left join used d on d.material_id = m.id
            left join replaced p on p.material_id = m.id
            left join cut_length c on c.material_id = m.id
            left join allowance w on w.material_id = m.id
            order by m.code
            SQL, [$order->id, $order->id, $order->id, $order->id, $order->id, $order->id]);
    }
}
