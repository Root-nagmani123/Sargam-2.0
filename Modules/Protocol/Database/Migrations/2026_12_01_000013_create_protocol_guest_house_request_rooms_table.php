<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('protocol_guest_house_request_rooms');
        Schema::enableForeignKeyConstraints();

        // The composite primary key must be declared inside CREATE TABLE. Laravel 9 adds it
        // with a separate ALTER, which fails with "1068 Multiple primary key defined" on
        // MySQL servers running sql_generate_invisible_primary_key=ON (an invisible
        // `my_row_id` PK is auto-added to any table created without one).
        $table = DB::getTablePrefix().'protocol_guest_house_request_rooms';
        DB::statement("
            CREATE TABLE `{$table}` (
                `guest_house_request_id` BIGINT UNSIGNED NOT NULL,
                `building_floor_room_mapping_pk` BIGINT UNSIGNED NOT NULL,
                PRIMARY KEY (`guest_house_request_id`, `building_floor_room_mapping_pk`),
                KEY `fk_protocol_guest_house_request_rooms_room` (`building_floor_room_mapping_pk`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");

        Schema::table('protocol_guest_house_request_rooms', function (Blueprint $table) {
            $table->foreign('guest_house_request_id', 'fk_protocol_guest_house_request_rooms_request')
                ->references('id')->on('protocol_guest_houses')->cascadeOnDelete();
        });

        // `building_floor_room_mapping` is not part of this dump; add the FK only if it exists.
        if (Schema::hasTable('building_floor_room_mapping')) {
            Schema::table('protocol_guest_house_request_rooms', function (Blueprint $table) {
                $table->foreign('building_floor_room_mapping_pk', 'fk_protocol_guest_house_request_rooms_room')
                    ->references('pk')->on('building_floor_room_mapping');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_guest_house_request_rooms');
    }
};
