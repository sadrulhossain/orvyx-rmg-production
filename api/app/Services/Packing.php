<?php

namespace App\Services;

use App\Models\Carton;
use App\Models\CartonLine;
use App\Models\Line;
use App\Models\Order;
use App\Models\PackingList;
use App\Models\StageCount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cartons, packing lists, and the order's move to packed and delivered. */
class Packing
{
    public function __construct(private readonly FloorTracking $floor, private readonly ProcessTemplates $templates) {}

    /**
     * Packs `count` cartons with the same contents. Each counts as received and passed by the packing stage, so no
     * more can be packed than the stages before it have passed.
     *
     * @param  array<string, mixed>  $data
     */
    public function pack(int $orderId, array $data, int $userId): void
    {
        $this->floor->onOrder($orderId, function (Order $order) use ($data, $userId): void {
            $stage = collect($this->templates->active($order))->firstWhere('type', 'packing')
                ?? $this->refuse('order', 'This order has no packing stage.');
            $line = Line::query()->with('section')->findOrFail($data['line_id']);

            if (! $line->is_active || $line->section->stage_type !== 'packing') {
                $this->refuse('line_id', 'Choose an active packing line.');
            }

            $lines = empty($data['batches']) ? array_values($data['lines']) : $this->batchOfEach($order);
            $count = (int) $data['count'];
            $this->requireWithinOrder($order, $lines, $count);

            $pieces = array_sum(array_column($lines, 'quantity'));
            $follows = $this->followsRule($order, $lines);
            $number = (int) $order->cartons()->max('number');

            for ($i = 0; $i < $count; $i++) {
                $carton = $order->cartons()->create(['number' => ++$number, 'line_id' => $line->id, 'pieces' => $pieces, 'follows_rule' => $follows,
                    'weight_kg' => $data['weight_kg'] ?? null, 'dimensions' => $data['dimensions'] ?? null]);

                foreach ($lines as $content) {
                    $carton->lines()->create($content);
                }

                $this->floor->add([
                    'order_id' => $order->id, 'stage_key' => $stage->key, 'line_id' => $line->id, 'carton_id' => $carton->id,
                    'work_date' => $data['work_date'], 'hour' => $data['hour'], 'quantity_in' => $pieces, 'quantity_out' => $pieces, 'user_id' => $userId,
                ]);
            }
        });
    }

    public function unpack(Carton $carton): void
    {
        $this->floor->onOrder($carton->order_id, function () use ($carton): void {
            $carton->refresh();

            if ($carton->getAttribute('packing_list_id') !== null) {
                $this->refuse('carton', 'This carton is on a packing list. Delete the list first.');
            }

            $carton->counts()->get()->each(fn (StageCount $c) => $this->floor->remove($c));
            $carton->delete();
        });
    }

    /** Puts the cartons not yet listed, from one number to another, on a new packing list. */
    public function makeList(Order $order, ?int $from, ?int $to, ?string $notes): PackingList
    {
        return $this->onShipping($order->id, function (Order $order) use ($from, $to, $notes): PackingList {
            $cartons = $order->cartons()->whereNull('packing_list_id')
                ->when($from, fn ($q) => $q->where('number', '>=', $from))
                ->when($to, fn ($q) => $q->where('number', '<=', $to))
                ->get();

            if ($cartons->isEmpty()) {
                $this->refuse('from', 'There are no unlisted cartons in that range.');
            }

            $list = $order->packingLists()->create(['number' => (int) $order->packingLists()->max('number') + 1, 'notes' => $notes]);
            $cartons->each(fn (Carton $c) => $c->update(['packing_list_id' => $list->id]));

            return $list;
        });
    }

    public function deleteList(PackingList $list): void
    {
        $this->onShipping($list->order_id, function () use ($list): void {
            if ($list->delivery()->exists()) {
                $this->refuse('list', 'This list has left the factory. Remove its delivery first.');
            }

            $list->cartons()->get()->each(fn (Carton $c) => $c->update(['packing_list_id' => null]));
            $list->delete();
        });
    }

    /** Declares packing finished; short shipments are allowed, so it is a person's decision. */
    public function close(Order $order): void
    {
        $this->onShipping($order->id, function (Order $order): void {
            if ($order->status !== 'in_production' || $order->cartons()->doesntExist()) {
                $this->refuse('order', 'Only an order in production with cartons can be marked packed.');
            }

            $order->update(['status' => 'packed']);
        });
    }

    public function reopen(Order $order): void
    {
        $this->onShipping($order->id, function (Order $order): void {
            if ($order->status !== 'packed') {
                $this->refuse('order', 'Only a packed order can be reopened.');
            }

            $order->update(['status' => 'in_production']);
        });
    }

    /**
     * Runs a change to lists or deliveries on a locked order, then sets packed or delivered to match what has left.
     *
     * @template T
     *
     * @param  \Closure(Order): T  $write
     * @return T
     */
    public function onShipping(int $orderId, \Closure $write): mixed
    {
        return DB::transaction(function () use ($orderId, $write): mixed {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);

            if (! in_array($order->status, ['in_production', 'packed', 'delivered'], true)) {
                $this->refuse('order', 'Shipping is for orders in production, packed or delivered.');
            }

            $result = $write($order);
            $this->sync($order);

            return $result;
        });
    }

    private function sync(Order $order): void
    {
        $waiting = $order->cartons()
            ->where(fn ($q) => $q->whereNull('packing_list_id')->orWhereNotIn('packing_list_id', $order->packingLists()->whereHas('delivery')->select('id')))
            ->exists();

        if ($order->status === 'packed' && ! $waiting) {
            $order->update(['status' => 'delivered']);
        } elseif ($order->status === 'delivered' && $waiting) {
            $order->update(['status' => 'packed']);
        }
    }

    /** @param  list<array{colour_id: int, size_id: int, quantity: int}>  $lines */
    private function requireWithinOrder(Order $order, array $lines, int $count): void
    {
        $key = fn (int|string $colour, int|string $size): string => "{$colour}:{$size}";
        $ordered = $order->lines()->get()->mapWithKeys(fn ($l) => [$key($l->colour_id, $l->size_id) => (int) $l->quantity]);
        $packed = CartonLine::query()->join('cartons', 'cartons.id', '=', 'carton_lines.carton_id')->where('cartons.order_id', $order->id)
            ->toBase()->groupBy('colour_id', 'size_id')->selectRaw('colour_id, size_id, sum(quantity) as total')->get()
            ->mapWithKeys(fn ($r) => [$key($r->colour_id, $r->size_id) => (int) $r->total]);
        $over = (int) config('orders.over_packing_percent');

        foreach ($lines as $line) {
            $at = $key($line['colour_id'], $line['size_id']);
            $limit = intdiv(($ordered[$at] ?? 0) * (100 + $over), 100);

            if (($packed[$at] ?? 0) + $count * $line['quantity'] > $limit) {
                $this->refuse('lines', 'More would be packed of a colour and size than the order allows.');
            }
        }
    }

    /** @param  list<array{colour_id: int, size_id: int, quantity: int}>  $lines */
    private function followsRule(Order $order, array $lines): bool
    {
        $rule = $order->packingRule()->first();

        // A batch of each colour sets its own carton size.
        if ($rule === null || ($rule->method !== 'batches' && array_sum(array_column($lines, 'quantity')) !== $rule->pieces_per_carton)) {
            return false;
        }

        $colours = count(array_unique(array_column($lines, 'colour_id')));

        if ($rule->method === 'batches') {
            return $this->sorted($lines) === $this->sorted($this->batchOfEach($order));
        }

        if ($rule->method === 'solid') {
            return count($lines) === 1;
        }

        if ($rule->method === 'size_ratio' && $colours !== 1) {
            return false;
        }

        $ratio = collect($rule->size_ratio ?? [])->mapWithKeys(fn (array $r) => [(int) $r['size_id'] => (int) $r['quantity']]);
        $sets = intdiv($rule->pieces_per_carton, max(1, (int) $ratio->sum()));
        $expected = $ratio->map(fn (int $q) => $q * $sets)->sortKeys()->all();
        $actual = collect($lines)->groupBy('size_id')->map(fn ($rows) => (int) $rows->sum('quantity'))->sortKeys()->all();

        return $expected === $actual;
    }

    /**
     * One batch of each colour of the order, by the size ratio: 4 colours give 48 pieces.
     *
     * @return list<array{colour_id: int, size_id: int, quantity: int}>
     */
    public function batchOfEach(Order $order): array
    {
        $ratio = (array) $order->getAttribute('size_ratio');

        if ($ratio === []) {
            $this->refuse('batches', 'Split the order by colour and size ratio first.');
        }

        $lines = [];

        foreach ($order->lines()->distinct()->orderBy('colour_id')->pluck('colour_id') as $colour) {
            foreach ($ratio as $size => $pieces) {
                $lines[] = ['colour_id' => (int) $colour, 'size_id' => (int) $size, 'quantity' => (int) $pieces];
            }
        }

        return $lines;
    }

    /**
     * @param  list<array{colour_id: int, size_id: int, quantity: int}>  $lines
     * @return array<string, int>
     */
    private function sorted(array $lines): array
    {
        $by = [];

        foreach ($lines as $l) {
            $by["{$l['colour_id']}:{$l['size_id']}"] = (int) $l['quantity'];
        }

        ksort($by);

        return $by;
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
