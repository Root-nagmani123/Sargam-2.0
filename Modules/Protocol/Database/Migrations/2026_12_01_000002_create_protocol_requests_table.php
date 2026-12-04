<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('protocol_requests');
        Schema::enableForeignKeyConstraints();
        Schema::create('protocol_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_number')->unique();
            $table->foreignId('batch_id')->index()->constrained('protocol_request_batches')->cascadeOnDelete();
            $table->string('request_type');
            $table->unsignedBigInteger('requestable_id');
            $table->string('requestable_type');
            $table->integer('user_id')->nullable();
            $table->unsignedBigInteger('employee_id')->index();
            $table->string('employee_department')->nullable();
            $table->string('status')->default('pending');
            $table->string('current_stage')->nullable();
            $table->unsignedBigInteger('protocol_staff_id')->nullable()->index();
            $table->unsignedBigInteger('recommended_to_id')->nullable()->index();
            $table->timestamp('recommended_at')->nullable();
            $table->unsignedBigInteger('decided_by_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['request_type', 'status']);
            $table->index(['requestable_id', 'requestable_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_requests');
    }
};
