<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('protocol_vehicle_passes', function (Blueprint $table) {
            $table->boolean('is_daily_booking')->default(false)->after('one_way_booking');
        });
    }

    public function down(): void
    {
        Schema::table('protocol_vehicle_passes', function (Blueprint $table) {
            $table->dropColumn('is_daily_booking');
        });
    }
};
