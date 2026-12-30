<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * COE Result Entry (Faculty), Fetch OMR Marks: whether the saved mark came from the OT's OMR sheet
 * (1) or was typed / imported (0). Fetching again updates or removes only OMR marks without asking,
 * e.g. when a sheet's roll number is corrected to another OT (2026-12-30).
 * Marks saved before read 0: the button asks before changing them.
 *
 *   ALTER TABLE coe_evaluation_marks ADD COLUMN from_omr tinyint(1) NOT NULL DEFAULT 0 AFTER marks;
 *
 * Idempotent. Without the column the button works, but asks before every replace / remove.
 */
return new class extends Migration
{
    private const TABLE = 'coe_evaluation_marks';

    public function up(): void
    {
        if (! Schema::hasColumn(self::TABLE, 'from_omr')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->boolean('from_omr')->default(false)->after('marks');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn(self::TABLE, 'from_omr')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropColumn('from_omr');
            });
        }
    }
};
