<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The one user who records a station or check point.
        Schema::create('station_users', function (Blueprint $table) {
            $table->id();
            $table->string('station_key', 40)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('qc_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('stage_key', 40);
            // The sewing line, for the check at its end.
            $table->foreignId('line_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->unsignedInteger('checked');
            $table->unsignedInteger('defective');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['order_id', 'stage_key']);
        });

        // Defective pieces by the process at fault. What is not reworked, recovered or scrapped is open.
        Schema::create('qc_defects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('qc_check_id')->constrained()->cascadeOnDelete();
            $table->string('process_key', 40);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('reworked')->default(0);
            $table->unsignedInteger('recovered')->default(0);
            $table->unsignedInteger('scrapped')->default(0);
            $table->timestamps();
        });

        Schema::create('faulty_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('qc_defect_id')->constrained()->cascadeOnDelete();
            $table->string('part', 100);
            $table->string('process_key', 40);
            $table->unsignedInteger('quantity');
            $table->timestamps();
        });

        Schema::table('stage_counts', fn (Blueprint $table) => $table->foreignId('qc_check_id')->nullable()->constrained()->cascadeOnDelete());

        Schema::table('cartons', function (Blueprint $table) {
            $table->decimal('weight_kg', 8, 3)->nullable();
            $table->string('dimensions', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cartons', fn (Blueprint $table) => $table->dropColumn(['weight_kg', 'dimensions']));
        Schema::table('stage_counts', fn (Blueprint $table) => $table->dropConstrainedForeignId('qc_check_id'));

        foreach (['faulty_parts', 'qc_defects', 'qc_checks', 'station_users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
