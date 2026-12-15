<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('protocol_approval_logs');
        Schema::enableForeignKeyConstraints();
        Schema::create('protocol_approval_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('protocol_request_id')->constrained('protocol_requests')->cascadeOnDelete();
            $table->string('action');
            $table->unsignedBigInteger('action_by_id');
            $table->string('action_by_role')->nullable();
            $table->unsignedBigInteger('recommended_to_id')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamp('action_at')->useCurrent()->useCurrentOnUpdate();
            $table->timestamps();

            $table->index(['protocol_request_id', 'action_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_approval_logs');
    }
};
