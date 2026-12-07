<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A client's version of a default process template (config/process_templates.php).
        Schema::create('process_templates', function (Blueprint $table) {
            $table->id();
            $table->string('garment_type', 40)->unique();
            $table->jsonb('stages');
            $table->timestamps();
        });

        // An order's own copy of its process template, taken when it is planned.
        Schema::create('order_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('label', 100);
            $table->string('type', 30);
            $table->jsonb('after');
            $table->string('rework_to', 40)->nullable();
            $table->boolean('optional')->default(false);
            $table->boolean('outsourceable')->default(false);
            $table->boolean('enabled')->default(true);
            $table->boolean('outsourced')->default(false);
            $table->unsignedInteger('sort');
            $table->timestamps();
            $table->unique(['order_id', 'key']);
        });

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->string('stage_type', 30);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('lines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->foreignId('section_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('operators')->default(0);
            $table->unsignedInteger('helpers')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('machines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->string('machine_type', 60)->nullable();
            $table->foreignId('line_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('operations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->string('stage_type', 30);
            $table->string('machine_type', 60)->nullable();
            // Standard minute value per piece.
            $table->decimal('smv', 8, 3);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('operation_breakdowns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('style_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->constrained()->restrictOnDelete();
            $table->string('stage_key', 40);
            $table->unsignedInteger('sequence');
            $table->decimal('smv', 8, 3);
            $table->timestamps();
            $table->unique(['style_id', 'stage_key', 'operation_id']);
        });

        Schema::create('line_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('line_id')->constrained()->restrictOnDelete();
            $table->string('stage_key', 40);
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('quantity');
            // What the target was worked out from, kept so a later change does not move it.
            $table->decimal('smv', 10, 3)->nullable();
            $table->unsignedInteger('workers');
            $table->decimal('efficiency_percent', 5, 2);
            $table->unsignedInteger('hourly_target');
            $table->timestamps();
            $table->index(['line_id', 'start_date']);
        });

        Schema::create('lays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->foreignId('line_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->foreignId('colour_id')->constrained()->restrictOnDelete();
            // Marker: pieces of each size in one ply, and its length in the fabric's unit.
            $table->jsonb('ratio');
            $table->decimal('marker_length', 10, 3);
            $table->decimal('marker_efficiency', 5, 2)->nullable();
            $table->string('status', 20)->default('draft');
            $table->date('lay_date');
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'number']);
        });

        Schema::create('lay_rolls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lay_id')->constrained()->cascadeOnDelete();
            $table->string('roll_number', 40);
            $table->string('shade_lot', 40);
            $table->unsignedInteger('plies');
            $table->decimal('fabric_used', 14, 4);
            $table->timestamps();
            $table->unique(['lay_id', 'roll_number']);
        });

        Schema::create('bundles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lay_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->foreignId('colour_id')->constrained()->restrictOnDelete();
            $table->foreignId('size_id')->constrained()->restrictOnDelete();
            $table->string('shade_lot', 40);
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['order_id', 'number']);
        });

        Schema::create('bundle_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bundle_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->unsignedInteger('quantity')->nullable();
            $table->decimal('fabric_used', 14, 4)->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        // Shade lots are known only at cutting and live on the bundles; planned batches never get one.
        Schema::table('batches', fn (Blueprint $table) => $table->dropColumn('shade_lot'));
    }

    public function down(): void
    {
        Schema::table('batches', fn (Blueprint $table) => $table->string('shade_lot', 40)->nullable());

        foreach (['bundle_events', 'bundles', 'lay_rolls', 'lays', 'line_allocations', 'operation_breakdowns', 'operations', 'machines', 'lines', 'sections', 'order_stages', 'process_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
