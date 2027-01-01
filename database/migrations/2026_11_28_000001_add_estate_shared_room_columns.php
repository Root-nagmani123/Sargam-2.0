<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estate shared rooms (Others chain) — see docs/estate-split-bill-and-billing-history.md.
 *
 *  - estate_house_master.max_occupants: how many Others occupants can share the room (1 = not shared).
 *  - estate_month_reading_details_other.sharing_count: how many occupants this bill row's charges
 *    were divided among (1 = not shared).
 *
 * Idempotent: a column already added on the server by hand is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('estate_house_master', 'max_occupants')) {
            Schema::table('estate_house_master', function (Blueprint $table) {
                $table->unsignedTinyInteger('max_occupants')->default(1)
                    ->comment('Others chain: occupants who can share this room; 1 = not shared')
                    ->after('used_home_status');
            });
        }

        if (! Schema::hasColumn('estate_month_reading_details_other', 'sharing_count')) {
            Schema::table('estate_month_reading_details_other', function (Blueprint $table) {
                $table->unsignedTinyInteger('sharing_count')->default(1)
                    ->comment('Occupants this bill row\'s charges were divided among; 1 = not shared')
                    ->after('meter_two');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('estate_month_reading_details_other', 'sharing_count')) {
            Schema::table('estate_month_reading_details_other', function (Blueprint $table) {
                $table->dropColumn('sharing_count');
            });
        }

        if (Schema::hasColumn('estate_house_master', 'max_occupants')) {
            Schema::table('estate_house_master', function (Blueprint $table) {
                $table->dropColumn('max_occupants');
            });
        }
    }
};
