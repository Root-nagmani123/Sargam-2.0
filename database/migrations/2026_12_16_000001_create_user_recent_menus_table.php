<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The sidebar menus a login opened lately (RecordRecentMenu), one row per menu with the last time,
 * shown on its dashboards as "Recently used". Kept short per login; the dashboard shows a row only
 * while the login's sidebar still shows that menu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_recent_menus')) {
            return;
        }
        Schema::create('user_recent_menus', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('menu_id');
            // Milliseconds: two pages a second apart must still sort newest first.
            $table->timestamp('used_at', 3);
            $table->unique(['user_id', 'menu_id']);
            $table->index(['user_id', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_recent_menus');
    }
};
