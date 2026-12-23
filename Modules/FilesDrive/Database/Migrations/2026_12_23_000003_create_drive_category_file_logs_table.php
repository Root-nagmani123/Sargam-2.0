<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drive_category_file_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('drive_category_id')->index();
            $table->string('drive_category_name', 150);
            $table->unsignedBigInteger('drive_category_file_id')->nullable()->index();
            $table->string('file_name', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 255)->nullable();
            $table->unsignedBigInteger('file_size');
            $table->string('action', 20);
            $table->unsignedBigInteger('employee_id')->nullable()->index();
            $table->timestamps();

            $table->index(['drive_category_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drive_category_file_logs');
    }
};
