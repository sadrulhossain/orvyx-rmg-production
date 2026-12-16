<?php

namespace Database\Seeders;

use App\Models\Buyer;
use App\Models\Colour;
use App\Models\Line;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Operation;
use App\Models\OperationBreakdown;
use App\Models\Operator;
use App\Models\Order;
use App\Models\Section;
use App\Models\Size;
use App\Models\Style;
use App\Models\Unit;
use App\Models\User;
use App\Services\Analytics;
use App\Services\Cutting;
use App\Services\FloorTracking;
use App\Services\LineLoading;
use App\Services\OrderPlanner;
use App\Services\QualityControl;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Made-up data to show the application: one buyer, one shirt style and three orders, one of them on the floor today.
 * Run by hand after the normal seeders, on a system without orders. It goes through the same services as the screens.
 */
class DemoSeeder extends Seeder
{
    public function run(OrderPlanner $planner, LineLoading $loading, Cutting $cutting, FloorTracking $floor, QualityControl $quality): void
    {
        if (Order::query()->exists()) {
            $this->command?->warn('DemoSeeder skipped: there are orders already.');

            return;
        }

        DB::transaction(function () use ($planner, $loading, $cutting, $floor, $quality): void {
            $today = Analytics::today();
            $day = fn (int $offset) => now()->parse($today)->addDays($offset)->format('Y-m-d');
            $by = User::query()->orderBy('id')->firstOrFail()->id;
            $id = fn (string $model, string $code) => $model::query()->where('code', $code)->firstOrFail()->id;

            $buyer = Buyer::query()->create(['code' => 'DEMO', 'name' => 'Demo Buyer']);
            $colour = Colour::query()->create(['code' => 'DEMO-NAVY', 'name' => 'Navy (demo)']);
            $material = fn (string $code, string $name, string $category, string $unit) => Material::query()->create([
                'code' => $code, 'name' => $name, 'material_category_id' => $id(MaterialCategory::class, $category), 'unit_id' => $id(Unit::class, $unit), 'wastage_percent' => '3',
            ])->id;
            $fabric = $material('DEMO-POPLIN', 'Cotton poplin (demo)', 'FABRIC', 'm');
            $button = $material('DEMO-BUTTON', 'Button (demo)', 'TRIM', 'pcs');

            $style = Style::query()->create(['code' => 'DEMO-SHIRT', 'name' => 'Demo shirt', 'buyer_id' => $buyer->id, 'garment_type' => 'woven_shirt']);
            $style->bomLines()->create(['material_id' => $fabric, 'consumption' => '1.6', 'wastage_percent' => '3']);
            $style->bomLines()->create(['material_id' => $button, 'consumption' => '8', 'wastage_percent' => '2']);
            $operation = Operation::query()->create(['code' => 'DEMO-JOIN', 'name' => 'Join and close (demo)', 'stage_type' => 'sewing', 'smv' => '12']);
            OperationBreakdown::query()->create(['style_id' => $style->id, 'operation_id' => $operation->id, 'stage_key' => 'assembly', 'sequence' => 1, 'smv' => '12']);

            $line = function (string $code, string $name, string $type, int $operators): Line {
                $section = Section::query()->firstOrCreate(['code' => 'DEMO-'.strtoupper($type)], ['name' => ucfirst(str_replace('_', ' ', $type)).' (demo)', 'stage_type' => $type]);

                return Line::query()->create(['code' => $code, 'name' => $name, 'section_id' => $section->id, 'operators' => $operators]);
            };
            $table = $line('DEMO-CT1', 'Cutting table 1', 'cutting', 4);
            $parts = $line('DEMO-P1', 'Parts line 1', 'sub_assembly', 12);
            $sewing = [$line('DEMO-S1', 'Sewing line 1', 'sewing', 20), $line('DEMO-S2', 'Sewing line 2', 'sewing', 20)];

            $sizes = [$id(Size::class, 'M') => 120, $id(Size::class, 'L') => 120];
            $order = function (string $number, int $delivery) use ($buyer, $style, $colour, $sizes, $day): Order {
                $order = Order::query()->create([
                    'number' => $number, 'buyer_id' => $buyer->id, 'style_id' => $style->id, 'status' => 'confirmed',
                    'order_date' => $day(-20), 'delivery_date' => $day($delivery),
                    'approval_date' => $day(-15), 'approval_reference' => 'DEMO-APPROVAL', 'approved_by' => 'Demo Buyer',
                ]);

                foreach ($sizes as $size => $quantity) {
                    $order->lines()->create(['colour_id' => $colour->id, 'size_id' => $size, 'quantity' => $quantity]);
                }

                foreach ($style->bomLines as $bom) {
                    $order->bomLines()->create($bom->only(['material_id', 'colour_id', 'size_id', 'consumption', 'wastage_percent']));
                }

                return $order;
            };

            $order('DEMO-003', 60);
            $planner->plan($order('DEMO-002', 30), ['batch_size' => 12, 'material_need_by' => $day(2), 'cutting_start' => $day(5)]);
            $running = $order('DEMO-001', 12);
            $planner->plan($running, ['batch_size' => 12, 'material_need_by' => $day(-10), 'cutting_start' => $day(-3)]);

            $lay = $running->lays()->create([
                'number' => 1, 'line_id' => $table->id, 'material_id' => $fabric, 'colour_id' => $colour->id,
                'ratio' => array_map(fn (int $size) => ['size_id' => $size, 'pieces' => 3], array_keys($sizes)),
                'marker_length' => '9.8', 'marker_efficiency' => '84', 'fabric_cut' => '392', 'lay_date' => $day(-2),
            ]);
            $lay->rolls()->create(['roll_number' => 'R-1', 'shade_lot' => 'A', 'plies' => 40, 'fabric_used' => '394']);
            $cutting->cut($lay);

            foreach ($sewing as $sewingLine) {
                $loading->allocate(['order_id' => $running->id, 'line_id' => $sewingLine->id, 'stage_key' => 'assembly', 'quantity' => 120, 'start_date' => $today]);
            }

            $count = fn (Line $on, string $stage, int $hour, int $in, int $out) => $floor->onOrder($running->id, fn () => $floor->add([
                'order_id' => $running->id, 'stage_key' => $stage, 'line_id' => $on->id, 'work_date' => $today, 'hour' => $hour,
                'quantity_in' => $in, 'quantity_out' => $out, 'user_id' => $by,
            ]));

            foreach (['collar', 'cuff', 'sleeve', 'front', 'back'] as $part) {
                $count($parts, $part, 8, 200, 180);
            }

            // Line 1 is close to its target; line 2 is behind.
            foreach ([9 => [60, 55], 10 => [30, 52], 11 => [0, 0]] as $hour => [$in, $out]) {
                if ($out > 0) {
                    $count($sewing[0], 'assembly', $hour, $in, $out);
                    $count($sewing[1], 'assembly', $hour, $in, intdiv($out, 3));
                }
            }

            $quality->record([
                'order_id' => $running->id, 'stage_key' => 'assembly', 'line_id' => $sewing[0]->id, 'defect_code' => 'open_seam',
                'quantity' => 4, 'action' => 'repaired', 'work_date' => $today, 'hour' => 10,
            ], $by);

            $pin = (string) random_int(100000, 999999);
            Operator::query()->create(['code' => 'DEMO1', 'name' => 'Demo operator', 'pin_hash' => Hash::make($pin)]);
            $this->command?->info("Demo data added. Operator DEMO1, PIN {$pin} (shown only now).");
        });
    }
}
