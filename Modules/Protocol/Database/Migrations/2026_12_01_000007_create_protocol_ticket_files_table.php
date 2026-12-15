<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('protocol_ticket_files');
        Schema::enableForeignKeyConstraints();
        Schema::create('protocol_ticket_files', function (Blueprint $table) {
            $table->collation = 'utf8mb4_general_ci';

            $table->id();
            $table->unsignedBigInteger('protocol_request_id');
            $table->unsignedBigInteger('uploaded_by_user_id');
            $table->string('file_path', 500);
            $table->string('original_name');
            $table->string('mime_type');
            $table->unsignedBigInteger('file_size');
            $table->timestamps();

            $table->index('protocol_request_id', 'idx_protocol_ticket_files_request');
            $table->foreign('protocol_request_id', 'fk_protocol_ticket_files_request')
                ->references('id')->on('protocol_requests')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_ticket_files');
    }
};
