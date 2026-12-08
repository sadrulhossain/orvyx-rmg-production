<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The lines a user works on. Without `floor_tracking.all_lines` these are the only ones they see.
        Schema::create('line_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['line_id', 'user_id']);
        });

        // The client's defect codes, seeded from config/defect_codes.php.
        Schema::create('defect_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->string('category', 40);
            $table->string('severity', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('outsourced_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('stage_key', 40);
            $table->string('vendor', 150);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('received')->default(0);
            $table->unsignedInteger('rejected')->default(0);
            $table->string('status', 20)->default('draft');
            $table->date('sent_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('defect_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // Where it was found.
            $table->string('stage_key', 40);
            $table->foreignId('line_id')->constrained()->restrictOnDelete();
            $table->foreignId('bundle_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('defect_code', 40);
            $table->string('severity', 20);
            $table->foreignId('operation_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('operator_ref', 40)->nullable();
            $table->unsignedInteger('quantity');
            $table->string('action', 20);
            $table->string('reject_grade', 10)->nullable();
            $table->date('work_date');
            $table->unsignedSmallInteger('hour');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['line_id', 'work_date']);
        });

        Schema::create('rework_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('defect_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('line_id')->constrained()->restrictOnDelete();
            $table->string('from_stage', 40);
            $table->string('to_stage', 40);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('passed')->default(0);
            $table->unsignedInteger('rejected')->default(0);
            $table->string('reject_grade', 10)->nullable();
            $table->string('status', 20)->default('open');
            $table->timestamps();
            $table->index(['status', 'line_id']);
        });

        // Parts replaced to save a faulty garment.
        Schema::create('part_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rework_job_id')->constrained()->cascadeOnDelete();
            $table->string('part', 100);
            $table->unsignedInteger('quantity');
            $table->timestamps();
        });

        // The ledger of what moved through each stage. A wrong entry is removed, never edited.
        Schema::create('stage_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('stage_key', 40);
            $table->foreignId('line_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('bundle_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->unsignedSmallInteger('hour');
            $table->unsignedInteger('quantity_in')->default(0);
            $table->unsignedInteger('quantity_out')->default(0);
            $table->unsignedInteger('quantity_rejected')->default(0);
            $table->unsignedInteger('quantity_reworked')->default(0);
            // Set when the count was made by quality or outsourced work, which then owns it.
            $table->foreignId('defect_entry_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('outsourced_job_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['order_id', 'stage_key']);
            $table->index(['line_id', 'work_date']);
        });

        // Hourly totals per line and stage, which the dashboards poll.
        Schema::create('line_hour_outputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('stage_key', 40);
            $table->date('work_date');
            $table->unsignedSmallInteger('hour');
            $table->unsignedInteger('quantity_in')->default(0);
            $table->unsignedInteger('quantity_out')->default(0);
            $table->unsignedInteger('quantity_rejected')->default(0);
            $table->unsignedInteger('quantity_reworked')->default(0);
            $table->timestamps();
            $table->unique(['line_id', 'work_date', 'hour', 'order_id', 'stage_key']);
        });

        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->date('inspection_date');
            $table->unsignedInteger('lot_quantity');
            $table->unsignedInteger('sample_size');
            $table->unsignedInteger('accept_limit');
            $table->unsignedInteger('defective')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['inspections', 'line_hour_outputs', 'stage_counts', 'part_recoveries', 'rework_jobs', 'defect_entries', 'outsourced_jobs', 'defect_codes', 'line_staff'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
