<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('protocol_vehicle_legs');
        Schema::enableForeignKeyConstraints();
        Schema::create('protocol_vehicle_legs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_pass_id')->index()->constrained('protocol_vehicle_passes')->cascadeOnDelete();
            $table->dateTime('date_time_from');
            $table->dateTime('date_time_to')->nullable();
            $table->enum('pickup_type', ['location', 'reference'])->default('location');
            $table->string('pickup_value');
            $table->time('pickup_time')->nullable();
            $table->enum('drop_type', ['location', 'reference'])->default('location');
            $table->string('drop_value');
            $table->time('drop_time')->nullable();
            $table->unsignedInteger('no_of_persons')->default(1);
            $table->text('remarks')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_vehicle_legs');
    }
};
