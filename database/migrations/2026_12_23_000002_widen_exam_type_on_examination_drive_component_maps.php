<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * examination_drive_component_maps.exam_type: 20 → 100 characters (tester, Dec 2026).
 *
 * The component stores the name of a Component Exam Type Master row, and that master
 * takes names up to 100 characters; "Written and Viva Voce" (21) failed with
 * SQLSTATE 1406 "Data too long for column 'exam_type'" on the faculty setup's Save.
 * Raw ALTER rather than ->change() (no doctrine/dbal); nullable and collation kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('examination_drive_component_maps', 'exam_type')) {
            return;
        }

        DB::statement('ALTER TABLE examination_drive_component_maps MODIFY exam_type VARCHAR(100) NULL');
    }

    public function down(): void
    {
        if (! Schema::hasColumn('examination_drive_component_maps', 'exam_type')) {
            return;
        }

        // Narrowing back would cut longer names; refuse rather than lose them.
        if (DB::table('examination_drive_component_maps')->whereRaw('CHAR_LENGTH(exam_type) > 20')->exists()) {
            throw new RuntimeException('Some components have an Exam Type longer than 20 characters; change them before rolling back.');
        }

        DB::statement('ALTER TABLE examination_drive_component_maps MODIFY exam_type VARCHAR(20) NULL');
    }
};
