<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('line_plan_operations', function (Blueprint $table) {
            $table->unsignedSmallInteger('station_no')->nullable();
        });

        // Plans made before stations existed: one station per operation, in sequence.
        DB::statement('UPDATE line_plan_operations SET station_no = r.n FROM (SELECT id, row_number() OVER (PARTITION BY line_plan_id ORDER BY sequence, id) AS n FROM line_plan_operations) r WHERE line_plan_operations.id = r.id');

        Schema::create('operator_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operator_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->timestamps();
            $table->unique(['operator_id', 'operation_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operator_skills');
        Schema::table('line_plan_operations', fn (Blueprint $table) => $table->dropColumn('station_no'));
    }
};
