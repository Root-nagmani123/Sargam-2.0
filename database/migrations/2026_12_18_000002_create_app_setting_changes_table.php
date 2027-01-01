<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per change to an app_settings switch, so it can be shown later who
 * turned a switch on or off and when; app_settings itself keeps only the last writer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_setting_changes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('key', 100)->index();
            $table->string('old_value', 255)->nullable();
            $table->string('new_value', 255)->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->timestamp('changed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_setting_changes');
    }
};
