<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buildings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('building_floors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['building_id', 'code']);
        });

        // The machine pool: where a machine is, and whether it can be put on a line.
        Schema::table('machines', function (Blueprint $table) {
            $table->string('tag_number', 40)->nullable()->unique();
            $table->foreignId('building_floor_id')->nullable()->constrained('building_floors')->restrictOnDelete();
            $table->string('status', 20)->default('available');
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->foreignId('building_floor_id')->nullable()->constrained('building_floors')->restrictOnDelete();
        });

        // A line setup: one order on one line, with its own copy of the operations.
        Schema::create('line_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('line_id')->constrained()->restrictOnDelete();
            $table->string('stage_key', 40);
            $table->unsignedInteger('hourly_target');
            $table->decimal('efficiency_percent', 5, 2);
            $table->date('start_date');
            $table->date('end_date');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'line_id', 'stage_key']);
        });

        Schema::create('line_plan_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('name', 100);
            $table->string('machine_type', 60)->nullable();
            $table->decimal('smv', 8, 3);
            $table->unsignedSmallInteger('machines_required')->default(0);
            $table->unsignedSmallInteger('operators_required')->default(0);
            $table->timestamps();
        });

        Schema::create('machine_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('line_plan_operation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('machine_id')->constrained()->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();
            $table->index(['machine_id', 'start_date', 'end_date']);
        });

        Schema::create('operator_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('line_plan_operation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operator_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['line_plan_operation_id', 'operator_id']);
        });

        // A saved setup, reused for similar styles.
        Schema::create('line_plan_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('stage_key', 40);
            $table->unsignedInteger('hourly_target');
            $table->decimal('efficiency_percent', 5, 2);
            $table->timestamps();
        });

        Schema::create('line_plan_template_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_plan_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('name', 100);
            $table->string('machine_type', 60)->nullable();
            $table->decimal('smv', 8, 3);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['line_plan_template_operations', 'line_plan_templates', 'operator_assignments', 'machine_assignments', 'line_plan_operations', 'line_plans'] as $name) {
            Schema::dropIfExists($name);
        }

        Schema::table('sections', fn (Blueprint $table) => $table->dropConstrainedForeignId('building_floor_id'));
        Schema::table('machines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('building_floor_id');
            $table->dropColumn(['tag_number', 'status']);
        });
        Schema::dropIfExists('building_floors');
        Schema::dropIfExists('buildings');
    }
};
