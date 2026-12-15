<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecm_choice_links', function (Blueprint $table) {
            // 1: a student may change their choice while the link is active; 0: choose once.
            $table->boolean('can_update')->default(false)->after('icon');
            // 'single': one ECM per course; 'multiple': several ECMs per course.
            $table->string('selection_mode', 10)->default('single')->after('can_update');
        });
    }

    public function down(): void
    {
        Schema::table('ecm_choice_links', function (Blueprint $table) {
            $table->dropColumn(['can_update', 'selection_mode']);
        });
    }
};
