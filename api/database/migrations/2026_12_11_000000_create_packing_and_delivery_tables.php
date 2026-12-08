<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packing_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'number']);
        });

        Schema::create('cartons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->foreignId('line_id')->constrained()->restrictOnDelete();
            $table->foreignId('packing_list_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('pieces');
            // False for a short or odd carton, such as the last of a colour.
            $table->boolean('follows_rule');
            $table->timestamps();
            $table->unique(['order_id', 'number']);
        });

        Schema::create('carton_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('carton_id')->constrained()->cascadeOnDelete();
            $table->foreignId('colour_id')->constrained()->restrictOnDelete();
            $table->foreignId('size_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['carton_id', 'colour_id', 'size_id']);
        });

        // One delivery note takes one packing list out of the factory.
        Schema::create('deliveries_out', function (Blueprint $table) {
            $table->id();
            $table->foreignId('packing_list_id')->unique()->constrained()->restrictOnDelete();
            $table->date('delivery_date');
            $table->string('destination', 200);
            $table->string('vehicle', 60)->nullable();
            $table->string('driver', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('buyer_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_out_id')->constrained('deliveries_out')->restrictOnDelete();
            $table->date('return_date');
            $table->unsignedInteger('quantity');
            $table->string('reason', 255);
            $table->timestamps();
        });

        // The packing stage is counted from its cartons.
        Schema::table('stage_counts', fn (Blueprint $table) => $table->foreignId('carton_id')->nullable()->constrained()->cascadeOnDelete());
    }

    public function down(): void
    {
        Schema::table('stage_counts', fn (Blueprint $table) => $table->dropConstrainedForeignId('carton_id'));

        foreach (['buyer_returns', 'deliveries_out', 'carton_lines', 'cartons', 'packing_lists'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
