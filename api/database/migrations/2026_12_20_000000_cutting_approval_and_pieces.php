<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The buyer's approval: the only start check of cutting.
        Schema::table('orders', function (Blueprint $table) {
            $table->date('approval_date')->nullable();
            $table->string('approval_reference', 100)->nullable();
            $table->string('approved_by', 100)->nullable();
        });

        // Fabric length that became pieces; what was used beyond it is wastage.
        Schema::table('lays', fn (Blueprint $table) => $table->decimal('fabric_cut', 14, 4)->nullable()->after('marker_efficiency'));

        // A bundle is one piece position of a size on the marker; its pieces are numbered by ply.
        Schema::table('bundles', function (Blueprint $table) {
            $table->unsignedSmallInteger('marker_position')->nullable()->after('size_id');
            $table->unsignedInteger('first_piece')->default(1)->after('shade_lot');
        });

        // Pieces are tracked by number only when found defective.
        Schema::table('defect_entries', fn (Blueprint $table) => $table->jsonb('piece_numbers')->nullable());
        Schema::table('bundle_events', fn (Blueprint $table) => $table->jsonb('piece_numbers')->nullable());
    }

    public function down(): void
    {
        Schema::table('bundle_events', fn (Blueprint $table) => $table->dropColumn('piece_numbers'));
        Schema::table('defect_entries', fn (Blueprint $table) => $table->dropColumn('piece_numbers'));
        Schema::table('bundles', fn (Blueprint $table) => $table->dropColumn(['marker_position', 'first_piece']));
        Schema::table('lays', fn (Blueprint $table) => $table->dropColumn('fabric_cut'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['approval_date', 'approval_reference', 'approved_by']));
    }
};
