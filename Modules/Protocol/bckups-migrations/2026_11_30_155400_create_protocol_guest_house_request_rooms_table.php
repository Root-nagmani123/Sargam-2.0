<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('protocol_guest_house_request_rooms')) {
            return;
        }

        if (! Schema::hasTable('protocol_guest_houses')) {
            throw new RuntimeException('Run the Protocol base schema before assigning guest house rooms.');
        }

        Schema::create('protocol_guest_house_request_rooms', function (Blueprint $table) {
            $table->unsignedBigInteger('guest_house_request_id');
            // Rooms come from building_floor_room_mapping (pk is BIGINT UNSIGNED)
            $table->unsignedBigInteger('building_floor_room_mapping_pk');
            $table->primary(
                ['guest_house_request_id', 'building_floor_room_mapping_pk'],
                'pk_protocol_guest_house_request_rooms'
            );
            $table->foreign('guest_house_request_id', 'fk_protocol_guest_house_request_rooms_request')
                ->references('id')
                ->on('protocol_guest_houses')
                ->cascadeOnDelete();
            $table->foreign('building_floor_room_mapping_pk', 'fk_protocol_guest_house_request_rooms_room')
                ->references('pk')
                ->on('building_floor_room_mapping')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_guest_house_request_rooms');
    }
};
