<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * COE → Room Master: a room's own seating layout (Excel) and hall image.
 *
 *   ALTER TABLE coe_venue_seat_layouts
 *     ADD COLUMN layout_grid  JSON         NULL AFTER scriber_seats,
 *     ADD COLUMN layout_file  VARCHAR(255) NULL AFTER layout_grid,
 *     ADD COLUMN layout_image VARCHAR(255) NULL AFTER layout_file;
 *
 * layout_grid = the desks read from the Excel (rows top = back of the hall, "D" desk,
 * "." gap); layout_file / layout_image = paths on the private `local` disk.
 * Idempotent: a column already there is left alone.
 */
return new class extends Migration
{
    private const TABLE = 'coe_venue_seat_layouts';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            if (! Schema::hasColumn(self::TABLE, 'layout_grid')) {
                $table->json('layout_grid')->nullable()->after('scriber_seats');
            }
            if (! Schema::hasColumn(self::TABLE, 'layout_file')) {
                $table->string('layout_file', 255)->nullable()->after('layout_grid');
            }
            if (! Schema::hasColumn(self::TABLE, 'layout_image')) {
                $table->string('layout_image', 255)->nullable()->after('layout_file');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            foreach (['layout_image', 'layout_file', 'layout_grid'] as $column) {
                if (Schema::hasColumn(self::TABLE, $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
