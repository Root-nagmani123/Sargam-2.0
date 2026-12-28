<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * COE Examination Drive: a free-text Topic per component, typed on the faculty setup page
 * (or the admin's Map Faculty page). Optional; NULL on rows saved before (2026-12-28).
 *
 *   ALTER TABLE examination_drive_component_maps
 *     ADD COLUMN topic varchar(255) NULL DEFAULT NULL AFTER component_master_pk;
 *
 * Idempotent: a column already added by the DBA is left as it is.
 */
return new class extends Migration
{
    private const TABLE = 'examination_drive_component_maps';

    public function up(): void
    {
        if (! Schema::hasColumn(self::TABLE, 'topic')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->string('topic', 255)->nullable()->after('component_master_pk');
            });
        }
    }

    /** Left in place: topics typed by the faculty must not be dropped by a rollback. */
    public function down(): void
    {
    }
};
