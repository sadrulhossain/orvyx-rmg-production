<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Values the planner types over what is learned, per garment type.
        Schema::create('planner_values', function (Blueprint $table) {
            $table->id();
            $table->string('garment_type', 40);
            // rate, mmp, smv or ramp (config/learning.php).
            $table->string('kind', 10);
            // The process key or ramp day; empty for the garment type itself.
            $table->string('subject', 40)->default('');
            $table->decimal('value', 10, 4);
            $table->timestamps();
            $table->unique(['garment_type', 'kind', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planner_values');
    }
};
