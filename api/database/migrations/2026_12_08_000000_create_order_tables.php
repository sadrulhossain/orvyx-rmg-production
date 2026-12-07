<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('styles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->foreignId('buyer_id')->constrained()->restrictOnDelete();
            // Stable key of a process template (config/process_templates.php).
            $table->string('garment_type', 40);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('buyer_id')->constrained()->restrictOnDelete();
            $table->foreignId('style_id')->constrained()->restrictOnDelete();
            $table->string('buyer_po', 60)->nullable();
            $table->date('order_date');
            $table->date('delivery_date');
            // Stable key of the "order" status flow (config/statuses.php).
            $table->string('status', 20)->default('draft')->index();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
        });

        // A bill of materials line belongs to a style, or to an order (its own copy).
        foreach (['style_bom_lines' => 'style_id', 'order_bom_lines' => 'order_id'] as $name => $parent) {
            Schema::create($name, function (Blueprint $table) use ($name, $parent) {
                $table->id();
                $table->foreignId($parent)->constrained()->cascadeOnDelete();
                $table->foreignId('material_id')->constrained()->restrictOnDelete();
                // Blank means every colour / every size.
                $table->foreignId('colour_id')->nullable()->constrained()->restrictOnDelete();
                $table->foreignId('size_id')->nullable()->constrained()->restrictOnDelete();
                // Per garment, in the material's unit.
                $table->decimal('consumption', 14, 4);
                $table->decimal('wastage_percent', 5, 2)->default(0);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
                $table->unique([$parent, 'material_id', 'colour_id', 'size_id'], "{$name}_line_unique")->nullsNotDistinct();
            });
        }

        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('colour_id')->constrained()->restrictOnDelete();
            $table->foreignId('size_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['order_id', 'colour_id', 'size_id']);
        });

        Schema::create('order_certifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('certification_code', 40);
            $table->timestamps();
            $table->foreign('certification_code')->references('code')->on('certifications')->restrictOnDelete();
            $table->unique(['order_id', 'certification_code']);
        });

        Schema::create('packing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('method', 30);
            $table->unsignedInteger('pieces_per_carton');
            // size id => pieces, for ratio packing.
            $table->jsonb('size_ratio')->nullable();
            $table->string('instructions', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('style_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('original_name', 150);
            $table->string('path', 255);
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });
        DB::statement('ALTER TABLE documents ADD CONSTRAINT documents_one_owner CHECK (num_nonnulls(style_id, order_id) = 1)');

        Schema::create('order_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('batch_size');
            $table->date('material_need_by');
            $table->date('cutting_start');
            $table->date('sewing_start')->nullable();
            $table->date('finishing_start')->nullable();
            $table->timestamps();
        });

        Schema::create('plan_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->decimal('required_quantity', 18, 4);
            $table->timestamps();
            $table->unique(['order_plan_id', 'material_id']);
        });

        // Quantities received per order and material. This edition has no store; entries are typed in.
        Schema::create('material_readiness', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 4);
            $table->date('received_on');
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->index(['order_id', 'material_id']);
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->foreignId('colour_id')->constrained()->restrictOnDelete();
            $table->foreignId('size_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            // Set at cutting: a batch is one size and one shade lot.
            $table->string('shade_lot', 40)->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'number']);
        });
    }

    public function down(): void
    {
        foreach (['batches', 'material_readiness', 'plan_materials', 'order_plans', 'documents', 'packing_rules', 'order_certifications', 'order_lines', 'order_bom_lines', 'style_bom_lines', 'orders', 'styles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
