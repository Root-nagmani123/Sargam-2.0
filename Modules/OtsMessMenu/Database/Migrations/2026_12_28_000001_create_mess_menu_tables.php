<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mess_recipe_master', function (Blueprint $table) {
            $table->bigIncrements('pk');
            $table->string('recipe_name', 150)->unique();
            $table->timestamps();
        });

        Schema::create('mess_daily_menus', function (Blueprint $table) {
            $table->bigIncrements('pk');
            $table->unsignedBigInteger('course_master_pk');
            $table->date('menu_date');
            $table->timestamps();
            $table->unique(['course_master_pk', 'menu_date'], 'mess_menu_course_date_unique');
            $table->index('menu_date');
        });

        Schema::create('mess_daily_menu_recipes', function (Blueprint $table) {
            $table->bigIncrements('pk');
            $table->unsignedBigInteger('mess_daily_menu_pk');
            $table->unsignedBigInteger('mess_recipe_master_pk');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['mess_daily_menu_pk', 'mess_recipe_master_pk'], 'mess_menu_recipe_unique');
            $table->foreign('mess_daily_menu_pk')->references('pk')->on('mess_daily_menus')->cascadeOnDelete();
            $table->foreign('mess_recipe_master_pk')->references('pk')->on('mess_recipe_master')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mess_daily_menu_recipes');
        Schema::dropIfExists('mess_daily_menus');
        Schema::dropIfExists('mess_recipe_master');
    }
};
