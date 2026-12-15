<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecm_limits', function (Blueprint $table) {
            $table->id();
            // course_master.pk and group_type_master_course_master_map.pk.
            // Indexed only, no foreign keys: those are shared legacy tables and a
            // constraint here must not block deletes made elsewhere in the app.
            $table->unsignedBigInteger('course_master_pk')->index();
            $table->unsignedBigInteger('group_map_pk');
            $table->foreignId('ecm_master_id')->constrained('ecm_masters')->cascadeOnDelete();
            $table->unsignedInteger('limit_value');
            $table->timestamps();

            // One limit per group + ECM; saves upsert against this key
            $table->unique(['group_map_pk', 'ecm_master_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecm_limits');
    }
};
