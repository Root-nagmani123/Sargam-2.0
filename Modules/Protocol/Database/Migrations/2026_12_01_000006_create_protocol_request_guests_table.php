<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('protocol_request_guests');
        Schema::enableForeignKeyConstraints();
        Schema::create('protocol_request_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->index()->constrained('protocol_request_batches')->cascadeOnDelete();
            $table->string('salutation', 20)->nullable();
            $table->string('guest_name');
            $table->unsignedTinyInteger('age')->nullable();
            $table->enum('sex', ['Male', 'Female'])->nullable();
            $table->string('designation')->nullable();
            $table->string('mobile_no');
            $table->string('email_id')->nullable();
            $table->string('guest_id_proof')->nullable();
            $table->boolean('is_main_guest')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_request_guests');
    }
};
