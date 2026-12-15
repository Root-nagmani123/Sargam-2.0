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
        Schema::create('protocol_ticket_journeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->index()->constrained('protocol_tickets')->cascadeOnDelete();
            $table->string('origin');
            $table->string('destination');
            $table->enum('ticket_type', ['Air', 'Rail', 'Bus'])->default('Air');
            $table->string('class')->nullable();
            $table->date('date_of_journey');
            $table->string('train_flight_bus_name')->nullable();
            $table->string('train_flight_bus_no')->nullable();
            $table->string('quota')->default('General');
            $table->boolean('book_if_waiting')->default(false);
            $table->string('meal_type', 155)->nullable();
            $table->string('payment_will_be_done_by')->default('Myself');
            $table->text('remarks')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_ticket_journeys');
    }
};
