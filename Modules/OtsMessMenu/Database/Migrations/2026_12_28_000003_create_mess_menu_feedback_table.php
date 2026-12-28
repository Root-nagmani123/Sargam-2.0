<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mess_menu_feedback', function (Blueprint $table) {
            $table->bigIncrements('pk');
            $table->unsignedBigInteger('mess_daily_menu_pk');
            $table->unsignedBigInteger('user_id');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('feedback');
            $table->timestamps();
            $table->index(['mess_daily_menu_pk', 'created_at'], 'mess_menu_feedback_menu_created_idx');
            $table->index(['user_id', 'created_at'], 'mess_menu_feedback_user_created_idx');
            $table->foreign('mess_daily_menu_pk')->references('pk')->on('mess_daily_menus')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mess_menu_feedback');
    }
};
