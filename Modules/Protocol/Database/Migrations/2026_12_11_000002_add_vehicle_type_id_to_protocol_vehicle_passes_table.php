<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A foreign key needs the same type on both sides, and a vehicle_types table created
        // by hand may use INT rather than BIGINT UNSIGNED, so copy the type of its id
        $idType = DB::selectOne(
            'SELECT COLUMN_TYPE AS type FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['vehicle_types', 'id']
        )?->type;

        if (! preg_match('/^(small|medium|big)?int(\(\d+\))?( unsigned)?$/i', (string) $idType)) {
            throw new RuntimeException("vehicle_types.id must be an integer column, found: " . ($idType ?? 'no id column'));
        }

        DB::statement("ALTER TABLE protocol_vehicle_passes ADD COLUMN vehicle_type_id {$idType} NULL");

        Schema::table('protocol_vehicle_passes', function (Blueprint $table) {
            $table->foreign('vehicle_type_id')->references('id')->on('vehicle_types')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('protocol_vehicle_passes', function (Blueprint $table) {
            $table->dropForeign(['vehicle_type_id']);
            $table->dropColumn('vehicle_type_id');
        });
    }
};
