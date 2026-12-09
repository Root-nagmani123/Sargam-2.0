<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('protocol_request_bills');
        Schema::enableForeignKeyConstraints();
        Schema::create('protocol_request_bills', function (Blueprint $table) {
            $table->collation = 'utf8mb4_general_ci';

            $table->id();
            $table->unsignedBigInteger('protocol_request_id');
            $table->string('request_type', 20);
            $table->decimal('meter_start', 12, 2)->nullable();
            $table->decimal('meter_end', 12, 2)->nullable();
            $table->decimal('total_km', 12, 2)->nullable();
            $table->decimal('rate_per_km', 12, 2)->nullable();
            $table->date('stay_date_from')->nullable();
            $table->date('stay_date_to')->nullable();
            $table->unsignedInteger('billable_days')->nullable();
            $table->decimal('rate_per_day', 12, 2)->nullable();
            $table->decimal('total_amount', 20, 2);
            $table->char('currency', 3)->default('INR');
            $table->unsignedBigInteger('created_by_user_id');
            $table->unsignedBigInteger('updated_by_user_id')->nullable();
            $table->timestamps();

            $table->unique('protocol_request_id', 'uq_protocol_request_bills_request');
            $table->foreign('protocol_request_id', 'fk_protocol_request_bills_request')
                ->references('id')->on('protocol_requests')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_request_bills');
    }
};
