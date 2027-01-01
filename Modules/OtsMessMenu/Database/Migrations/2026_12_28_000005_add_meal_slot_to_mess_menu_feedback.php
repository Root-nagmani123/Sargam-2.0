<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mess_menu_feedback', function (Blueprint $table) {
            $table->string('meal_slot', 20)->default('General')->after('mess_daily_menu_pk');
        });
    }

    public function down(): void
    {
        Schema::table('mess_menu_feedback', function (Blueprint $table) {
            $table->dropColumn('meal_slot');
        });
    }
};
