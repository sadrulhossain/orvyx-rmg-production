<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money is an integer in 1/10000 of the quotation's currency; the rate is the BDT value of one unit.
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('style_id')->constrained()->restrictOnDelete();
            $table->foreignId('buyer_id')->constrained()->restrictOnDelete();
            $table->string('status', 16)->default('draft');
            $table->string('currency', 3)->default('USD');
            $table->decimal('exchange_rate', 18, 6)->default(1);
            $table->unsignedInteger('order_quantity');
            $table->unsignedSmallInteger('production_days');
            $table->unsignedSmallInteger('total_lines')->nullable();
            $table->unsignedSmallInteger('lines_required')->nullable();
            $table->unsignedSmallInteger('machines_per_line')->nullable();
            // Pieces per line per hour, typed by hand.
            $table->unsignedInteger('normal_rate')->nullable();
            // Profit per batch: an amount, or a percent of goods plus manufacturing.
            $table->bigInteger('profit_amount')->nullable();
            $table->decimal('profit_percent', 7, 2)->nullable();
            // List of {colour_id, quantity|null}; size id => pieces in one batch.
            $table->jsonb('colours')->nullable();
            $table->jsonb('size_ratio')->nullable();
            // Frozen when the quotation is confirmed; unit_price is the quoted (rounded) price per piece.
            $table->bigInteger('batch_price')->nullable();
            $table->bigInteger('unit_price')->nullable();
            $table->foreignId('order_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            // goods (bill of materials, per batch), lump (lump sum per batch) or cost (manufacturing cost head).
            $table->string('kind', 8);
            $table->unsignedSmallInteger('position');
            // Key of config('quotations.cost_heads') for a cost line.
            $table->string('cost_key', 40)->nullable();
            $table->foreignId('material_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description', 150)->nullable();
            $table->string('unit_label', 20)->nullable();
            $table->decimal('quantity', 14, 4)->nullable();
            $table->bigInteger('unit_price')->nullable();
            $table->bigInteger('amount')->default(0);
            $table->timestamps();
        });

        // The price agreed with the buyer (per piece, in the order's currency) and the days it was priced for.
        Schema::table('orders', function (Blueprint $table) {
            $table->bigInteger('unit_price')->nullable()->after('exchange_rate');
            $table->unsignedSmallInteger('production_days')->nullable()->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['unit_price', 'production_days']);
        });
        Schema::dropIfExists('quotation_lines');
        Schema::dropIfExists('quotations');
    }
};
