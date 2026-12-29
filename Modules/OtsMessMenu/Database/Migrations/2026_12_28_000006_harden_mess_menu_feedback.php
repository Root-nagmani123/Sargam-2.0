<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feedback is final, so duplicates are reported rather than deleted automatically.
        $duplicates = DB::table('mess_menu_feedback')->select('mess_daily_menu_pk', 'meal_slot', 'user_id')
            ->groupBy('mess_daily_menu_pk', 'meal_slot', 'user_id')->havingRaw('COUNT(*) > 1')->get();
        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException('Remove duplicate rows from mess_menu_feedback first: ' . $duplicates->toJson());
        }

        Schema::table('mess_menu_feedback', function (Blueprint $table) {
            $table->unique(['mess_daily_menu_pk', 'meal_slot', 'user_id'], 'mess_feedback_once_unique');
            $table->dropForeign(['mess_daily_menu_pk']);
        });
        Schema::table('mess_menu_feedback', function (Blueprint $table) {
            $table->foreign('mess_daily_menu_pk')->references('pk')->on('mess_daily_menus')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mess_menu_feedback', function (Blueprint $table) {
            $table->dropForeign(['mess_daily_menu_pk']);
            $table->dropUnique('mess_feedback_once_unique');
        });
        Schema::table('mess_menu_feedback', function (Blueprint $table) {
            $table->foreign('mess_daily_menu_pk')->references('pk')->on('mess_daily_menus')->cascadeOnDelete();
        });
    }
};
