<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mess_daily_menu_recipes', function (Blueprint $table) {
            $table->string('meal_slot', 20)->default('Breakfast')->after('mess_recipe_master_pk');
            // The original unique index starts with this FK column, so MySQL
            // may be using it to support the menu FK. Preserve that support
            // with a dedicated index before replacing the unique constraint.
            $table->index('mess_daily_menu_pk', 'mess_menu_recipe_menu_fk_idx');
            $table->dropUnique('mess_menu_recipe_unique');
            $table->unique(['mess_daily_menu_pk', 'meal_slot', 'mess_recipe_master_pk'], 'mess_menu_meal_recipe_unique');
        });
    }

    public function down(): void
    {
        // The old index allows a recipe only once per menu: keep the first row of each.
        $duplicates = DB::table('mess_daily_menu_recipes')
            ->select('mess_daily_menu_pk', 'mess_recipe_master_pk')
            ->selectRaw('MIN(pk) as keep_pk')
            ->groupBy('mess_daily_menu_pk', 'mess_recipe_master_pk')
            ->havingRaw('COUNT(*) > 1')->get();
        foreach ($duplicates as $row) {
            DB::table('mess_daily_menu_recipes')
                ->where('mess_daily_menu_pk', $row->mess_daily_menu_pk)
                ->where('mess_recipe_master_pk', $row->mess_recipe_master_pk)
                ->where('pk', '!=', $row->keep_pk)->delete();
        }

        Schema::table('mess_daily_menu_recipes', function (Blueprint $table) {
            $table->dropUnique('mess_menu_meal_recipe_unique');
            $table->dropColumn('meal_slot');
            $table->unique(['mess_daily_menu_pk', 'mess_recipe_master_pk'], 'mess_menu_recipe_unique');
            // Keep the standalone FK index: MySQL may still have the FK bound
            // to it after rollback, so removing it can fail on some versions.
        });
    }
};
