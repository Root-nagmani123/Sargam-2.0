<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\FilesDrive\Entities\DriveCategory;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(DriveCategory::TABLE, function (Blueprint $table) {
            $table->id();
            $table->string('drive_name', 150)->unique();
            $table->string('status', 16)->default(DriveCategory::STATUS_ACTIVE)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(DriveCategory::TABLE);
    }
};
