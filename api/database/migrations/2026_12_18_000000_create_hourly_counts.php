<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the line supervisor types each hour. Kept with what a later learning phase needs.
        Schema::create('hourly_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('line_id')->constrained()->restrictOnDelete();
            // Stable key of the style's garment type, as it was when the count was typed.
            $table->string('garment_type', 40);
            $table->date('work_date');
            $table->unsignedSmallInteger('day_number');
            // The hour that starts at this time, 0 to 23.
            $table->unsignedSmallInteger('hour');
            $table->unsignedInteger('quantity');
            $table->boolean('overtime')->default(false);
            // Machines on the line that day: assigned from the RP8 pool, and entered in the planner's line setup.
            $table->unsignedSmallInteger('machines_assigned')->default(0);
            $table->unsignedSmallInteger('machines_planned')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['order_id', 'line_id', 'work_date', 'hour']);
            $table->index(['line_id', 'work_date']);
        });

        Schema::table('orders', function (Blueprint $table) {
            // A finished order the planner does not want learned from.
            $table->boolean('is_abnormal')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('is_abnormal'));
        Schema::dropIfExists('hourly_counts');
    }
};
