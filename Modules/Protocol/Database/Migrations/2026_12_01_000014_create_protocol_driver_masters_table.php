<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('protocol_driver_masters');
        Schema::enableForeignKeyConstraints();
        Schema::create('protocol_driver_masters', function (Blueprint $table) {
            $table->id();
            $table->string('name')->index();
            $table->string('type')->index();
            $table->date('dob');
            $table->string('driver_no')->unique();
            $table->string('driving_licence_no')->unique();
            $table->date('licence_expiry_date')->index();
            $table->date('hiring_date')->index();
            $table->string('helper_one')->nullable();
            $table->string('helper_two')->nullable();
            $table->text('note_about_driver')->nullable();
            $table->unsignedBigInteger('country_id')->index();
            $table->unsignedBigInteger('state_id')->index();
            $table->unsignedBigInteger('city_id')->index();
            $table->string('postal_code', 20)->index();
            $table->string('email', 150)->index();
            $table->text('address');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_driver_masters');
    }
};
