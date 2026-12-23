<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\FilesDrive\Entities\DriveCategory;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drive_category_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drive_category_id')->constrained(DriveCategory::TABLE)->restrictOnDelete();
            $table->string('file_name', 255);
            $table->string('original_name', 255);
            $table->string('storage_path', 512)->unique();
            $table->string('mime_type', 255)->nullable();
            $table->unsignedBigInteger('file_size');
            $table->unsignedBigInteger('uploaded_by')->index();
            $table->timestamps();

            $table->unique(['drive_category_id', 'file_name']);
            $table->index(['drive_category_id', 'created_at']);
        });

        Schema::create('drive_upload_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('drive_category_id')->constrained(DriveCategory::TABLE)->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('original_name', 255);
            $table->string('desired_name', 200);
            $table->string('extension', 20)->nullable();
            $table->string('mime_type', 255)->nullable();
            $table->unsignedBigInteger('file_size');
            $table->unsignedInteger('chunk_size');
            $table->unsignedInteger('total_chunks');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drive_upload_sessions');
        Schema::dropIfExists('drive_category_files');
    }
};
