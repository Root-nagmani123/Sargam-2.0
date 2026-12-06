<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('protocol_guest_houses');
        Schema::enableForeignKeyConstraints();
        Schema::create('protocol_guest_houses', function (Blueprint $table) {
            $table->id();
            $table->date('date_from');
            $table->date('date_to');
            $table->unsignedInteger('no_of_guests')->nullable();
            $table->unsignedInteger('no_of_rooms');
            $table->text('remarks')->nullable();
            $table->string('payment_done_by')->default('Myself');
            $table->string('assigned_guest_house')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_guest_houses');
    }
};
