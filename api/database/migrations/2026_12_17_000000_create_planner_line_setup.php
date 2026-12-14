<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Processes of a garment type: the planner's overrides of config/garment_processes.php.
        Schema::create('garment_processes', function (Blueprint $table) {
            $table->id();
            $table->string('garment_type', 40);
            $table->string('process_key', 40);
            $table->string('name', 100);
            $table->unsignedSmallInteger('sequence');
            // The source marks the complicated ones with an asterisk; the meaning is still to be confirmed.
            $table->boolean('complicated')->default(false);
            // Needs expert workers and more machines. Only a hint.
            $table->boolean('delicate')->default(false);
            $table->timestamps();
            $table->unique(['garment_type', 'process_key']);
        });

        Schema::table('lines', function (Blueprint $table) {
            $table->unsignedSmallInteger('machine_capacity')->nullable();
        });

        // An order on one line, over some dates; the machines and operators are entered per process.
        Schema::create('order_line_setups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('line_id')->constrained()->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('target_override')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'line_id']);
        });

        Schema::create('order_line_setup_processes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_line_setup_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('process_key', 40);
            $table->string('name', 100);
            $table->boolean('complicated')->default(false);
            $table->boolean('delicate')->default(false);
            $table->unsignedSmallInteger('operators')->default(0);
            $table->timestamps();
            $table->unique(['order_line_setup_id', 'process_key']);
        });

        // Machine types are free labels.
        Schema::create('order_line_setup_machines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_line_setup_process_id')->constrained()->cascadeOnDelete();
            $table->string('machine_type', 60);
            $table->unsignedSmallInteger('quantity');
            $table->timestamps();
            $table->unique(['order_line_setup_process_id', 'machine_type'], 'setup_machine_unique');
        });

        // Dated history of changes to a line's allocation.
        Schema::create('line_setup_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_line_setup_id')->constrained()->cascadeOnDelete();
            $table->date('effective_from');
            $table->string('reason', 255);
            $table->jsonb('before');
            $table->jsonb('after');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('line_setup_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('garment_type', 40);
            $table->timestamps();
        });

        Schema::create('line_setup_template_processes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_setup_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('process_key', 40);
            $table->string('name', 100);
            $table->boolean('complicated')->default(false);
            $table->boolean('delicate')->default(false);
            $table->unsignedSmallInteger('operators')->default(0);
            // List of {machine_type, quantity}.
            $table->jsonb('machines');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['line_setup_template_processes', 'line_setup_templates', 'line_setup_moves', 'order_line_setup_machines', 'order_line_setup_processes', 'order_line_setups', 'garment_processes'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('lines', fn (Blueprint $table) => $table->dropColumn('machine_capacity'));
    }
};
