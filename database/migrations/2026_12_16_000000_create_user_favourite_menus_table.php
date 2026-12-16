<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A login's favourite sidebar menus, shown at the top of its dashboards. A row only remembers the
 * choice: the dashboard shows a favourite while the login's sidebar still shows that menu, so a
 * revoked permission or a disabled menu hides it without touching this table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_favourite_menus')) {
            return;
        }
        Schema::create('user_favourite_menus', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('menu_id');
            $table->timestamps();
            $table->unique(['user_id', 'menu_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_favourite_menus');
    }
};
