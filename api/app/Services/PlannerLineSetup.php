<?php

namespace App\Services;

use App\Models\GarmentProcess;
use App\Models\Line;
use App\Models\LineSetupTemplate;
use App\Models\Machine;
use App\Models\MachineAssignment;
use App\Models\Order;
use App\Models\OrderLineSetup;
use App\Support\Audit;
use App\Support\Settings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Line setup entered by the planner: for each process of the garment on each line, the machine types and quantities
 * and the operators. Nothing is predicted. The system only refuses what cannot be: more machines than are free on
 * the dates, a line over its capacity, a line on two orders at once.
 */
class PlannerLineSetup
{
    /** Orders whose lines are or will be in use. */
    private const OPEN = ['confirmed', 'planned', 'in_production'];

    /**
     * The ordered processes of a garment type: the planner's list when there is one, else the defaults.
     *
     * @return list<array{process_key: string, name: string, complicated: bool, delicate: bool}>
     */
    public function processes(string $garmentType): array
    {
        $own = GarmentProcess::query()->where('garment_type', $garmentType)->orderBy('sequence')->orderBy('id')->get();

        if ($own->isNotEmpty()) {
            return $own->map(fn (GarmentProcess $p) => ['process_key' => $p->process_key, 'name' => $p->name, 'complicated' => $p->complicated, 'delicate' => $p->delicate])->all();
        }

        $defaults = (array) config("garment_processes.defaults.{$garmentType}", []);

        return array_map(fn (string $key, array $p) => ['process_key' => $key, 'name' => $p['name'], 'complicated' => $p['complicated'], 'delicate' => false], array_keys($defaults), $defaults);
    }

    /** @param  list<array{process_key: string, name: string, complicated?: bool, delicate?: bool}>  $rows */
    public function saveProcesses(string $garmentType, array $rows): void
    {
        DB::transaction(function () use ($garmentType, $rows): void {
            GarmentProcess::query()->where('garment_type', $garmentType)->get()->each->delete();

            foreach ($rows as $i => $row) {
                GarmentProcess::query()->create([
                    'garment_type' => $garmentType, 'process_key' => $row['process_key'], 'name' => $row['name'], 'sequence' => $i + 1,
                    'complicated' => (bool) ($row['complicated'] ?? false), 'delicate' => (bool) ($row['delicate'] ?? false),
                ]);
            }
        });
    }

    /**
     * The floor model: what the floor can hold against the lines and machines planned.
     *
     * @return array{area_sqft: int, footprint_sqft: int, lines: int, machines_per_line: int, capacity_by_area: int, capacity_by_lines: int}
     */
    public function floor(): array
    {
        $area = (int) Settings::get('floor_area_sqft');
        $footprint = max(1, (int) Settings::get('machine_footprint_sqft'));
        $lines = (int) Settings::get('floor_lines');
        $perLine = (int) Settings::get('machines_per_line');

        return [
            'area_sqft' => $area, 'footprint_sqft' => $footprint, 'lines' => $lines, 'machines_per_line' => $perLine,
            'capacity_by_area' => intdiv($area, $footprint), 'capacity_by_lines' => $lines * $perLine,
        ];
    }

    /**
     * Target per hour per line = quantity / (production days x hours a day x lines), unrounded and rounded up.
     *
     * @return array{quantity: int, days: int, hours: int, lines: int, unrounded: string|null, rounded: int|null}
     */
    public function target(Order $order): array
    {
        $setups = $order->lineSetups()->get();
        $quantity = (int) $order->lines()->sum('quantity');
        $hours = (int) Settings::get('production_hours_per_day');
        $first = $setups->map(fn (OrderLineSetup $s) => $s->start_date->format('Y-m-d'))->min();
        $last = $setups->map(fn (OrderLineSetup $s) => $s->end_date->format('Y-m-d'))->max();
        // An order from a quotation is planned for the days it was priced for.
        $days = $order->production_days ?? ($setups->isEmpty() ? 0 : (int) abs(Carbon::parse($first)->diffInDays(Carbon::parse($last))) + 1);
        $lines = $setups->count();
        $divisor = $days * $hours * $lines;

        if ($divisor === 0) {
            return ['quantity' => $quantity, 'days' => $days, 'hours' => $hours, 'lines' => $lines, 'unrounded' => null, 'rounded' => null];
        }

        $raw = BigDecimal::of($quantity)->dividedBy($divisor, 2, RoundingMode::HalfUp);

        return [
            'quantity' => $quantity, 'days' => $days, 'hours' => $hours, 'lines' => $lines,
            'unrounded' => (string) $raw, 'rounded' => (int) (string) BigDecimal::of($quantity)->dividedBy($divisor, 0, RoundingMode::Up),
        ];
    }

    /**
     * Creates or replaces the setup of an order on a line. Changing the allocation of a saved setup needs a date and a
     * reason; the change is kept as a dated move.
     *
     * @param  array<string, mixed>  $data  line_id, start_date, end_date, target_override, processes, effective_from, reason
     */
    public function save(Order $order, array $data): OrderLineSetup
    {
        return DB::transaction(function () use ($order, $data): OrderLineSetup {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! in_array($order->status, self::OPEN, true)) {
                $this->refuse('order', 'Set lines up for a confirmed, planned or running order.');
            }

            $line = Line::query()->findOrFail($data['line_id']);
            $setup = OrderLineSetup::query()->where(['order_id' => $order->id, 'line_id' => $line->id])->first();
            $rows = $this->rows($order, $data['processes'] ?? []);
            $start = (string) $data['start_date'];
            $end = (string) $data['end_date'];

            if ($end < $start) {
                $this->refuse('end_date', 'The end date comes before the start date.');
            }

            if (! $line->is_active) {
                $this->refuse('line_id', 'This line is not active.');
            }

            $clash = OrderLineSetup::query()->with('order')->where('line_id', $line->id)->where('order_id', '!=', $order->id)
                ->where('start_date', '<=', $end)->where('end_date', '>=', $start)
                ->whereHas('order', fn (Builder $q) => $q->whereIn('status', self::OPEN))->first();

            if ($clash !== null) {
                $this->refuse('line_id', "{$line->code} is already on order {$clash->order->number} from {$clash->start_date->format('Y-m-d')} to {$clash->end_date->format('Y-m-d')}.");
            }

            $this->checkMachines($rows, $line, $start, $end, $setup?->id);

            $before = $setup === null ? null : $this->allocation($setup);

            if ($setup === null) {
                $setup = OrderLineSetup::query()->create(['order_id' => $order->id, 'line_id' => $line->id, 'start_date' => $start, 'end_date' => $end, 'target_override' => $data['target_override'] ?? null]);
            } else {
                $setup->update(['start_date' => $start, 'end_date' => $end, 'target_override' => $data['target_override'] ?? null]);
                $setup->processes()->get()->each->delete();
            }

            foreach ($rows as $i => $row) {
                $process = $setup->processes()->create([
                    'sequence' => $i + 1, 'process_key' => $row['process_key'], 'name' => $row['name'], 'complicated' => $row['complicated'],
                    'delicate' => $row['delicate'], 'operators' => $row['operators'],
                ]);

                foreach ($row['machines'] as $m) {
                    $process->machines()->create($m);
                }
            }

            $after = $this->allocation($setup->refresh());

            if ($before !== null && $before !== $after) {
                if (empty($data['effective_from']) || empty($data['reason'])) {
                    $this->refuse('reason', 'Give the date the change applies from and the reason for it.');
                }

                $setup->moves()->create([
                    'effective_from' => $data['effective_from'], 'reason' => $data['reason'], 'before' => $before, 'after' => $after, 'user_id' => auth()->id(),
                ]);
            }

            Audit::record('line_setup_saved', $setup, ['allocation' => $before ?? []], ['allocation' => $after]);

            return $setup;
        });
    }

    public function remove(OrderLineSetup $setup): void
    {
        DB::transaction(fn () => $setup->delete());
    }

    /**
     * The same setup, compared as plain data.
     *
     * @return list<array{process_key: string, operators: int, machines: list<array{machine_type: string, quantity: int}>}>
     */
    public function allocation(OrderLineSetup $setup): array
    {
        return $setup->processes()->with('machines')->get()->map(fn ($p) => [
            'process_key' => $p->process_key,
            'operators' => $p->operators,
            'machines' => $p->machines->sortBy('machine_type')->map(fn ($m) => ['machine_type' => $m->machine_type, 'quantity' => $m->quantity])->values()->all(),
        ])->all();
    }

    /**
     * Active lines that no other open order holds on those dates.
     *
     * @return Collection<int, Line>
     */
    public function availableLines(string $start, string $end, ?int $exceptOrder = null): Collection
    {
        $busy = OrderLineSetup::query()->where('start_date', '<=', $end)->where('end_date', '>=', $start)
            ->when($exceptOrder, fn (Builder $q) => $q->where('order_id', '!=', $exceptOrder))
            ->whereHas('order', fn (Builder $q) => $q->whereIn('status', self::OPEN))->select('line_id');

        return Line::query()->where('is_active', true)->whereNotIn('id', $busy)->orderBy('code')->get();
    }

    /** Keeps the setup of an order on a line as a template for its garment type. */
    public function saveTemplate(OrderLineSetup $setup, string $name): LineSetupTemplate
    {
        return DB::transaction(function () use ($setup, $name): LineSetupTemplate {
            $template = LineSetupTemplate::query()->create(['name' => $name, 'garment_type' => $setup->order->style->garment_type]);

            foreach ($setup->processes()->with('machines')->get() as $p) {
                $template->processes()->create([
                    'sequence' => $p->sequence, 'process_key' => $p->process_key, 'name' => $p->name, 'complicated' => $p->complicated, 'delicate' => $p->delicate,
                    'operators' => $p->operators, 'machines' => $p->machines->map(fn ($m) => ['machine_type' => $m->machine_type, 'quantity' => $m->quantity])->all(),
                ]);
            }

            return $template;
        });
    }

    /**
     * A template's processes as the rows of a setup: the order gets its own copy, so later template edits never reach it.
     *
     * @return list<array<string, mixed>>
     */
    public function templateRows(LineSetupTemplate $template): array
    {
        return $template->processes->map(fn ($p) => [
            'process_key' => $p->process_key, 'operators' => $p->operators, 'delicate' => $p->delicate, 'machines' => $p->machines,
        ])->all();
    }

    /**
     * @param  list<array<string, mixed>>  $input
     * @return list<array{process_key: string, name: string, complicated: bool, delicate: bool, operators: int, machines: list<array{machine_type: string, quantity: int}>}>
     */
    private function rows(Order $order, array $input): array
    {
        $known = collect($this->processes($order->style->garment_type))->keyBy('process_key');
        $rows = [];

        foreach ($input as $i => $row) {
            $process = $known[$row['process_key']] ?? null;

            if ($process === null) {
                $this->refuse("processes.{$i}.process_key", 'This process is not on the list of the garment type.');
            }

            $machines = [];

            foreach ($row['machines'] ?? [] as $m) {
                $type = trim((string) $m['machine_type']);
                $machines[$type] = ($machines[$type] ?? 0) + (int) $m['quantity'];
            }

            $rows[] = [
                'process_key' => $row['process_key'], 'name' => $process['name'], 'complicated' => $process['complicated'],
                'delicate' => (bool) ($row['delicate'] ?? $process['delicate']), 'operators' => (int) ($row['operators'] ?? 0),
                'machines' => array_map(fn (string $t, int $q) => ['machine_type' => $t, 'quantity' => $q], array_keys($machines), $machines),
            ];
        }

        return $rows;
    }

    /**
     * Refuses more machines than the line holds, or than are free of that type on the dates.
     *
     * @param  list<array{machines: list<array{machine_type: string, quantity: int}>}>  $rows
     */
    private function checkMachines(array $rows, Line $line, string $start, string $end, ?int $ownSetup): void
    {
        $byType = [];

        foreach ($rows as $row) {
            foreach ($row['machines'] as $m) {
                $byType[$m['machine_type']] = ($byType[$m['machine_type']] ?? 0) + $m['quantity'];
            }
        }

        $capacity = $line->machine_capacity ?? (int) Settings::get('machines_per_line');

        if (array_sum($byType) > $capacity) {
            $this->refuse('processes', "{$line->code} holds at most {$capacity} machines; this setup has ".array_sum($byType).'.');
        }

        foreach ($byType as $type => $quantity) {
            $free = $this->free($type, $start, $end, $ownSetup);

            if ($quantity > $free) {
                $this->refuse('processes', "Only {$free} {$type} machines are free from {$start} to {$end}; this setup needs {$quantity}.");
            }
        }
    }

    /** Machines of a type in the pool, less those held by other open orders' setups and by RP8 assignments on those dates. */
    public function free(string $type, string $start, string $end, ?int $exceptSetup = null): int
    {
        $pool = Machine::query()->where('machine_type', $type)->where('is_active', true)->where('status', 'available');
        $held = (int) DB::table('order_line_setup_machines as m')
            ->join('order_line_setup_processes as p', 'p.id', '=', 'm.order_line_setup_process_id')
            ->join('order_line_setups as s', 's.id', '=', 'p.order_line_setup_id')
            ->join('orders as o', 'o.id', '=', 's.order_id')
            ->where('m.machine_type', $type)->whereIn('o.status', self::OPEN)
            ->where('s.start_date', '<=', $end)->where('s.end_date', '>=', $start)
            ->when($exceptSetup, fn ($q) => $q->where('s.id', '!=', $exceptSetup))
            ->sum('m.quantity');
        $assigned = MachineAssignment::query()->whereIn('machine_id', (clone $pool)->select('id'))
            ->where('start_date', '<=', $end)->where('end_date', '>=', $start)
            ->whereHas('plan.order', fn (Builder $q) => $q->whereIn('status', ['planned', 'in_production']))->distinct()->count('machine_id');

        return max(0, (clone $pool)->count() - $held - $assigned);
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
