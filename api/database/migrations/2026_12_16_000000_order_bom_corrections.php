<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Unit conversion per item: how many stock units make one purchase unit (144 buttons = 1 gross).
        Schema::table('materials', function (Blueprint $table) {
            $table->foreignId('purchase_unit_id')->nullable()->after('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('purchase_factor', 14, 4)->nullable()->after('purchase_unit_id');
        });

        foreach (['style_bom_lines', 'order_bom_lines'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                // Keys of config('orders.bom_bases') and config('orders.roundings').
                $table->string('basis', 12)->default('per_piece')->after('size_id');
                $table->string('rounding', 16)->default('none')->after('wastage_percent');
                // One per set of all colours: the batches counted are the total divided by the number of colours.
                $table->boolean('by_colour_set')->default(false)->after('rounding');
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            // Money is stored as an integer in 1/10000 of its currency; the rate is the BDT value of one unit.
            $table->string('currency', 3)->default('BDT')->after('delivery_date');
            $table->decimal('exchange_rate', 18, 6)->default(1)->after('currency');
            // size id => pieces in one batch; the pieces add up to the batch size.
            $table->jsonb('size_ratio')->nullable()->after('exchange_rate');
        });

        // A batch is a pack of one colour in the order's size ratio, so it no longer has one size.
        Schema::table('batches', function (Blueprint $table) {
            $table->foreignId('size_id')->nullable()->change();
        });

        Schema::table('plan_materials', function (Blueprint $table) {
            $table->decimal('raw_quantity', 18, 4)->nullable()->after('required_quantity');
            $table->decimal('rounding_loss', 18, 4)->default(0)->after('raw_quantity');
            $table->decimal('purchase_quantity', 18, 4)->nullable()->after('rounding_loss');
            $table->foreignId('purchase_unit_id')->nullable()->after('purchase_quantity')->constrained('units')->restrictOnDelete();
            // The inputs of each bill of materials line behind the figure.
            $table->jsonb('inputs')->nullable()->after('purchase_unit_id');
        });

        DB::table('plan_materials')->update(['raw_quantity' => DB::raw('required_quantity')]);

        Schema::table('styles', function (Blueprint $table) {
            $table->string('label_main', 100)->nullable();
            $table->string('label_size', 100)->nullable();
            $table->string('label_care', 100)->nullable();
            // List of {fibre, percent}; the percents add up to 100.
            $table->jsonb('fabric_composition')->nullable();
            $table->string('fabric_quality', 100)->nullable();
            $table->string('fabric_certification', 40)->nullable();
            $table->string('supplier_preference', 150)->nullable();
            $table->unsignedSmallInteger('buttons_front')->nullable();
            $table->unsignedSmallInteger('buttons_cuff')->nullable();
            $table->unsignedSmallInteger('pocket_count')->nullable();
            $table->string('wash_instruction', 500)->nullable();
            $table->foreign('fabric_certification')->references('code')->on('certifications')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('styles', function (Blueprint $table) {
            $table->dropForeign(['fabric_certification']);
            $table->dropColumn(['label_main', 'label_size', 'label_care', 'fabric_composition', 'fabric_quality', 'fabric_certification', 'supplier_preference', 'buttons_front', 'buttons_cuff', 'pocket_count', 'wash_instruction']);
        });
        Schema::table('plan_materials', function (Blueprint $table) {
            $table->dropConstrainedForeignId('purchase_unit_id');
            $table->dropColumn(['raw_quantity', 'rounding_loss', 'purchase_quantity', 'inputs']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['currency', 'exchange_rate', 'size_ratio']);
        });
        foreach (['style_bom_lines', 'order_bom_lines'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['basis', 'rounding', 'by_colour_set']);
            });
        }
        Schema::table('materials', function (Blueprint $table) {
            $table->dropConstrainedForeignId('purchase_unit_id');
            $table->dropColumn('purchase_factor');
        });
    }
};
