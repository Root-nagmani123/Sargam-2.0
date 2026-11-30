<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('protocol_ticket_journeys');
        Schema::enableForeignKeyConstraints();
        Schema::create('protocol_vehicle_passes', function (Blueprint $table) {
            $table->id();
            $table->string('vehicle_type')->nullable();
            $table->boolean('one_way_booking')->default(false);
            $table->string('payment_will_be_done_by')->default('Myself');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_vehicle_passes');
    }
};
