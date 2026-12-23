<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drive_upload_sessions', function (Blueprint $table) {
            $table->unsignedBigInteger('original_file_size')->default(0);
            $table->boolean('is_compressed')->default(false);
        });

        Schema::table('drive_category_files', function (Blueprint $table) {
            $table->boolean('storage_compressed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('drive_category_files', function (Blueprint $table) {
            $table->dropColumn('storage_compressed');
        });

        Schema::table('drive_upload_sessions', function (Blueprint $table) {
            $table->dropColumn(['original_file_size', 'is_compressed']);
        });
    }
};
