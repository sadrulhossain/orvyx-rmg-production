<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Factory workers who enter work at shared computers. They have no sign-in of their own.
        Schema::create('operators', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('pin_hash');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamps();
        });

        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_station')->default(false));

        foreach (['stage_counts', 'defect_entries'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreignId('operator_id')->nullable()->constrained()->restrictOnDelete());
        }
    }

    public function down(): void
    {
        foreach (['stage_counts', 'defect_entries'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('operator_id'));
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_station'));
        Schema::dropIfExists('operators');
    }
};
